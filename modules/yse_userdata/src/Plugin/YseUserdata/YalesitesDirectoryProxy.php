<?php

declare(strict_types=1);

namespace Drupal\yse_userdata\Plugin\YseUserdata;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\yse_userdata\Attribute\YseUserdata;
use Drupal\yse_userdata\YseUserdataException;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ServerException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * YseUserdata plugin to fetch data from the Yalesites L7 Service.
 */
#[YseUserdata(
  id: 'yalesites_dirproxy',
  title: new TranslatableMarkup('Yalesites Directory Proxy Lookup'),
  help: new TranslatableMarkup('YSE Userdata plugin to fetch data from the Yalesites L7 Service.'),
)]
class YalesitesDirectoryProxy extends YseUserdataPluginBase {

  public function __construct(
    array $configuration,
    $plugin_id,
    array $plugin_definition,
    #[Autowire(service: 'cache.yse_userdata')]
    CacheBackendInterface $cache_service,
    ConfigFactoryInterface $config_factory,
    #[Autowire(service: 'logger.channel.yse_userdata')]
    LoggerInterface $logger,
    protected ClientInterface $httpClient,
    protected FileSystemInterface $fileSystem,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $cache_service, $config_factory, $logger);
  }

  /**
   * {@inheritdoc}
   */
  public function getExpectedKeys($options = NULL) {
    return ['upi', 'title'];
  }

  /**
   * {@inheritdoc}
   */
  protected function doFetchUserdataFromQuery() {
    if (!$this->lookupkey) {
      throw new YseUserdataException("No lookupkey specified", $this->getPluginId(), __FUNCTION__);
    }

    $userdata = [];
    $record = $this->retrieveDirectoryRecord();

    if ($record) {
      $userdata = $this->gatherAttributes($record);
    }
    else {
      $this->logger->notice('No directory record for user %lookupkey', ['%lookupkey' => $this->lookupkey]);
    }

    // After a lookup by UPI, the NetID is needed to cache the data.
    if (!$this->getNetid() && !empty($userdata['netid'])) {
      $this->setNetid($userdata['netid']);
    }

    return $userdata;
  }

  /**
   * Validates a file Userdata key.
   *
   * @return bool
   *   TRUE if the key is valid.
   *
   * @throws \Drupal\yse_userdata\YseUserdataException
   *   In case the key is invalid.
   */
  protected function validateKey($key, $method) {
    if (!is_int($key) && !is_string($key)) {
      throw new YseUserdataException("Invalid Userdata key specified", $this->getPluginId(), $method);
    }
    if (!in_array($key, $this->getExpectedKeys(), TRUE)) {
      throw new YseUserdataException("Invalid Userdata key '{$key}' specified", $this->getPluginId(), $method);
    }
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  protected function dofetchUserdata($key = NULL) {
    // Awkward to say fetch here but get and set are for the user object only.
    if ($key === NULL) {
      return $this->userdata;
    }
    $this->validateKey($key, __FUNCTION__);
    return $this->userdata[$key] ?? NULL;
  }

  /**
   * Looks the user up in the directory service.
   *
   * The address and the credentials are read from the secrets file, not from
   * configuration.
   *
   * @return array|null
   *   The directory record, or NULL if there is none.
   */
  protected function retrieveDirectoryRecord(): ?array {
    $path = $this->fileSystem->realpath('private://secrets.json');
    $secrets = $path && is_file($path) ? json_decode((string) file_get_contents($path), TRUE) : NULL;
    $name = $secrets['ys_directory_service_name'] ?? NULL;
    $pass = $secrets['ys_directory_service_pass'] ?? NULL;
    if (empty($name) || empty($pass)) {
      $this->logger->warning('The credentials of the directory service are missing in private://secrets.json.');
      return NULL;
    }

    $host = $secrets['ys_directory_service_host'] ?? '';
    $path = $secrets['ys_directory_service_path'] ?? '';
    // A key of 8 digits is a UPI. This is only useful for migrations, not for
    // registrations with CAS.
    $argument = is_numeric($this->lookupkey) && strlen((string) $this->lookupkey) === 8 ? 'upi' : 'netid';
    $context = ['%lookupkey' => $this->lookupkey];

    try {
      $response = $this->httpClient->request('GET', "https://{$host}/{$path}", [
        'auth' => [$name, $pass],
        'query' => ['outputformat' => 'json', $argument => $this->lookupkey],
        'headers' => ['Accept' => 'application/json'],
      ]);
      $results = Json::decode((string) $response->getBody());

      if (!is_array($results)) {
        $this->logger->notice('json_decode failed with data of type %type for user %lookupkey', $context + ['%type' => gettype($results)]);
      }
      elseif (!empty($results['root'])) {
        $this->logger->notice('Lookup did not return a record for %lookupkey: %errmsg', $context + ['%errmsg' => $results['root']['message'] ?? '']);
      }
      elseif (!empty($results['ServiceResponse'])) {
        $record = $results['ServiceResponse']['Record'] ?? NULL;
        if ($record && is_array($record)) {
          return $record;
        }
        $this->logger->notice('ServiceResponse did not return a record for %lookupkey', $context);
      }
      else {
        $this->logger->notice('Server did not contain a record for %lookupkey', $context);
      }
    }
    catch (ServerException $e) {
      $this->logger->notice('Error: %err', ['%err' => $this->getErrorMessage($e->getResponse())]);
    }
    catch (RequestException) {
      $this->logger->notice('A network error occurred.');
    }
    catch (\Exception) {
      // Fallback, in case of other exception.
      $this->logger->notice('An error occurred.');
    }
    return NULL;
  }

  /**
   * Gets the error message from a response of the gateway.
   */
  protected function getErrorMessage(ResponseInterface $response): string {
    $format = $response->getHeaderLine('Content-Type');
    $body = (string) $response->getBody();
    $message = NULL;
    if (str_contains($format, 'xml')) {
      $xml = @simplexml_load_string($body);
      $status = $xml !== FALSE ? $xml->xpath('//*[local-name()="policyResult" or local-name()="policyresult"]/@status') : NULL;
      $message = $status ? (string) $status[0] : NULL;
    }
    elseif (str_contains($format, 'json')) {
      $message = Json::decode($body)['Error']['Message'] ?? NULL;
    }
    return is_string($message) && $message !== '' ? $message : 'Gateway did not like this request.';
  }

  /**
   * Reforms a directory record and makes it a flat userdata array.
   *
   * @param array $rec
   *   The directory record.
   *
   * @return array
   *   The userdata. Attributes that the directory did not return are left out.
   */
  protected function gatherAttributes(array $rec): array {
    $user_data = [];
    $attributes = [
      'firstname' => ['FirstName'],
      'lastname' => ['LastName'],
      'email' => ['EmailAddress'],
      'phone' => ['WorkPhone'],
      'title' => ['DirectoryTitle'],
      'department' => ['DepartmentName', 'PrimaryDepartmentName'],
      'division' => ['PlanningUnitName', 'PrimaryDivisionName'],
      'primary_affiliation' => ['PrimaryAffiliation'],
      'netid' => ['NetId'],
      'upi' => ['Upi'],
    ];
    foreach ($attributes as $key => $sources) {
      foreach ($sources as $source) {
        if (isset($rec[$source])) {
          $user_data[$key] = $rec[$source];
          break;
        }
      }
    }
    if (isset($rec['FirstName'], $rec['LastName'])) {
      $user_data['name'] = $rec['FirstName'] . ' ' . $rec['LastName'];
    }

    // Set up attributes for the role mapping of CAS Attributes. What the roles
    // mean depends on its configuration.
    $has = fn (string $role): bool => ($rec["has{$role}Role"] ?? NULL) === 'Y';

    // Postdocs and postgrads are considered staff, but the directory sets
    // faculty.
    $title = $user_data['title'] ?? NULL;
    $is_staff = $has('Employee') || $has('Affiliate')
      || (is_string($title) && preg_match('/post[- ]?(doc|grad)/i', $title));

    foreach (['Employee', 'Student', 'Alumnus', 'Member', 'Affiliate', 'Staff'] as $role) {
      if ($has($role)) {
        $user_data["has{$role}Role"] = 'Y';
      }
    }
    if ($has('Faculty')) {
      $user_data['hasFacultyRole'] = $is_staff ? 'N' : 'Y';
    }
    if ($is_staff && ($has('Employee') || $has('Faculty') || $has('Affiliate'))) {
      $user_data['hasStaffRole'] = 'Y';
    }

    return $user_data;
  }

}
