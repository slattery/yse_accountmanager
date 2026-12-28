<?php

declare(strict_types=1);

namespace Drupal\yse_userdata\Traits;

/**
 * Maps directory data to the fields of a profile.
 */
trait YseProfileRepackagingTrait {

  /**
   * Map userdata response on to YSE specific profile entity.
   *
   * The owner of the profile (uid) must be added afterwards.
   *
   * This should grow into part of a real yse_detail_profile module...
   *
   * @param array $ysedat
   *   The array returned from lookup.
   *
   * @return array
   *   An array ready to add to a new YSE profile object.
   */
  public function profileprep($ysedat) {
    $ysedat = $this->primarytypetarget($ysedat);
    $affiliation = $ysedat['primary_affiliation'] ?? NULL;

    if ($affiliation === 'STUDENT') {
      $ysedat = $this->studenttypetarget($ysedat);
    }

    $profileprepped = [
      'title' => $ysedat['name'] ?? NULL,
      'field_profile_name_surnames' => $ysedat['lastname'] ?? NULL,
      'field_profile_name_given' => $ysedat['firstname'] ?? NULL,
      'field_contact_email' => $ysedat['email'] ?? NULL,
      'field_yse_netid' => $ysedat['netid'] ?? NULL,
      'field_yse_upi' => $ysedat['upi'] ?? NULL,
      'field_student_year_integer' => $ysedat['year_integer'] ?? NULL,
      'status' => $ysedat['status'],
      'field_yse_alias_shortcut' => $this->slugify($ysedat['name'] ?? ''),
    ];

    if (in_array($affiliation, ['STAFF', 'FACULTY', 'EMPLOYEE', 'AFFILIATE'], TRUE)) {
      $profileprepped['field_profile_position'] = $ysedat['title'] ?? NULL;
    }
    if (!empty($ysedat['degree_type_taxref'])) {
      $profileprepped['field_student_degree_type_taxref'] = $ysedat['degree_type_taxref'];
    }
    if (!empty($ysedat['degree_xtra_taxref'])) {
      $profileprepped['field_student_degree_xtra_taxref'] = $ysedat['degree_xtra_taxref'];
    }
    if (!empty($ysedat['restype_taxref'])) {
      $profileprepped['field_primary_restype_taxref'] = $ysedat['restype_taxref'];
    }

    return $profileprepped;
  }

  /**
   * Adds the terms and the graduation year of a student.
   *
   * @param array $ysedat
   *   The array returned from lookup. The keys joint, jointdegree, degree and
   *   expgraddate are used.
   *
   * @return array
   *   The array, with degree_xtra_taxref, degree_type_taxref and year_integer
   *   if they could be found.
   */
  public function studenttypetarget($ysedat) {
    $manager = \Drupal::entityTypeManager()->getStorage('taxonomy_term');

    if (!empty($ysedat['joint']) && !empty($ysedat['jointdegree'])) {
      $joint = strtolower('Joint: ' . $ysedat['jointdegree']);
      foreach ($manager->loadTree('student_degrees_extra') as $term) {
        if (strtolower($term->name) === $joint) {
          $ysedat['degree_xtra_taxref'] = ['target_id' => $term->tid];
        }
      }
    }

    if (!empty($ysedat['degree'])) {
      if ($ysedat['degree'] === 'MEM5') {
        $ysedat['degree'] = 'MEM';
      }
      foreach ($manager->loadTree('student_degree_types', 0, 2) as $term) {
        if (strtolower($term->name) === strtolower($ysedat['degree'])) {
          $ysedat['degree_type_taxref'] = ['target_id' => $term->tid];
        }
      }
    }

    if (!empty($ysedat['expgraddate'])) {
      // Should always give us YYYY.
      $ysedat['year_integer'] = date_parse($ysedat['expgraddate'])['year'];
    }
    return $ysedat;
  }

  /**
   * Adds the resource type of a person, and the status of their profile.
   *
   * @param array $ysedat
   *   The array returned from lookup. The keys title and primary_affiliation
   *   are used.
   *
   * @return array
   *   The array, with restype_taxref if there is a matching term. The status is
   *   1 if there is one, and 0 otherwise.
   */
  public function primarytypetarget($ysedat) {
    $title = is_string($ysedat['title'] ?? NULL) ? $ysedat['title'] : '';
    $affiliation = $ysedat['primary_affiliation'] ?? NULL;
    $primarytype = NULL;
    if (preg_match('/post[- ]?doc/i', $title)) {
      $primarytype = 'postdoc';
    }
    elseif (preg_match('/post[- ]?grad/i', $title)) {
      $primarytype = 'staff';
    }
    elseif (in_array($affiliation, ['STAFF', 'FACULTY', 'STUDENT', 'EMPLOYEE', 'AFFILIATE'], TRUE)) {
      $primarytype = strtolower($affiliation);
    }

    $ysedat['status'] = 0;
    // Vocab should be a config setting - in a trait though?
    $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadTree('admin_primary_resource_types');
    foreach ($terms as $term) {
      if (strtolower($term->name) === $primarytype) {
        $ysedat['status'] = 1;
        $ysedat['restype_taxref'] = ['target_id' => $term->tid];
      }
    }
    return $ysedat;
  }

  /**
   * Turns a name into a short form for addresses.
   *
   * @param string $string
   *   The string needing slugifying.
   *
   * @return string
   *   The slugged string.
   */
  protected function slugify($string) {
    $string = (string) iconv('UTF-8', 'ASCII//TRANSLIT', $string);
    $string = preg_replace('/[^a-z0-9- ]/i', '', $string);
    $string = str_replace(' ', '-', $string);
    return strtolower(trim($string, '-'));
  }

}
