<?php

namespace Drupal\skill_management\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * JSON API for the skill selector.
 *
 * The user-skill endpoints always work on the current visitor. Logged-in
 * users' skills are saved as user_skill entities. Anonymous visitors (the
 * public demo) get their own list kept in their session, so visitors never
 * see or change each other's skills.
 */
class SkillApiController extends ControllerBase {

  /**
   * Session key for an anonymous visitor's skills.
   */
  const SESSION_KEY = 'skill_management.skills';

  /**
   * Most skills an anonymous visitor can keep in their session.
   */
  const MAX_SESSION_SKILLS = 50;

  /**
   * Longest experience accepted, in months (50 years).
   */
  const MAX_MONTHS = 600;

  /**
   * GET /api/skills?search=... : up to 20 skills whose name matches.
   */
  public function search(Request $request) {
    $q = mb_substr(trim((string) $request->query->get('search', '')), 0, 100);

    $items = [];
    if ($q !== '') {
      $ids = $this->entityTypeManager()->getStorage('skill')->getQuery()
        ->accessCheck(FALSE)
        // Escape % and _ so they match literally instead of as wildcards.
        ->condition('name', '%' . \Drupal::database()->escapeLike($q) . '%', 'LIKE')
        ->sort('name')
        ->range(0, 20)
        ->execute();

      foreach ($this->loadSkills($ids) as $skill) {
        $items[] = $this->skillData($skill);
      }
    }

    // Results only change when a skill is added, edited or deleted, so they
    // can be cached (per search term) until then.
    $response = new CacheableJsonResponse($items);
    $response->addCacheableDependency(
      (new CacheableMetadata())
        ->setCacheTags(['skill_list'])
        ->setCacheContexts(['url.query_args:search'])
    );
    return $response;
  }

  /**
   * GET /api/user-skills : the current visitor's saved skills.
   */
  public function getUserSkills(Request $request) {
    $saved = $this->savedSkills($request);
    $skills = $this->loadSkills(array_keys($saved));

    $items = [];
    foreach ($saved as $skill_id => $entry) {
      if (isset($skills[$skill_id])) {
        $items[] = $this->userSkillData($skills[$skill_id], $entry['experience'], $entry['unit']);
      }
    }
    return new JsonResponse($items);
  }

  /**
   * POST /api/user-skills/save : saves skills for the current visitor.
   *
   * Body: {"skills": [{"id": 3, "experience": 2, "unit": "years"}]}.
   * The level is worked out here from the experience; any level or user_id
   * sent by the client is ignored.
   */
  public function saveUserSkills(Request $request) {
    $data = json_decode($request->getContent(), TRUE);
    if (!is_array($data) || !isset($data['skills']) || !is_array($data['skills']) || !$data['skills']) {
      return new JsonResponse(['error' => 'Invalid payload'], 400);
    }

    // Validate everything before saving anything.
    $entries = [];
    foreach ($data['skills'] as $s) {
      $id = filter_var($s['id'] ?? NULL, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      $experience = filter_var($s['experience'] ?? NULL, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
      $unit = $s['unit'] ?? 'years';
      if ($id === FALSE || $experience === FALSE || !in_array($unit, ['years', 'months'], TRUE)) {
        return new JsonResponse(['error' => 'Each skill needs a numeric id, a whole-number experience and a unit of years or months'], 400);
      }
      if ($this->toMonths($experience, $unit) > self::MAX_MONTHS) {
        return new JsonResponse(['error' => 'Experience can be at most 50 years'], 400);
      }
      $entries[$id] = ['experience' => $experience, 'unit' => $unit];
    }

    $skills = $this->loadSkills(array_keys($entries));
    if (count($skills) !== count($entries)) {
      return new JsonResponse(['error' => 'Unknown skill'], 400);
    }

    if ($this->currentUser()->isAuthenticated()) {
      $storage = $this->entityTypeManager()->getStorage('user_skill');
      foreach ($entries as $skill_id => $entry) {
        // Update this user's entry for this skill, or create it.
        $existing = $this->userSkillEntities([$skill_id]);
        $entity = $existing ? reset($existing) : $storage->create([
          'user_id' => $this->currentUser()->id(),
          'skill_id' => $skill_id,
        ]);
        $entity->set('experience', $entry['experience']);
        $entity->set('unit', $entry['unit']);
        $entity->save();
      }
    }
    else {
      $session = $request->getSession();
      $saved = $entries + $session->get(self::SESSION_KEY, []);
      if (count($saved) > self::MAX_SESSION_SKILLS) {
        return new JsonResponse(['error' => 'You can save up to ' . self::MAX_SESSION_SKILLS . ' skills'], 400);
      }
      $session->set(self::SESSION_KEY, $saved);
    }

    $items = [];
    foreach ($entries as $skill_id => $entry) {
      $items[] = $this->userSkillData($skills[$skill_id], $entry['experience'], $entry['unit']);
    }
    return new JsonResponse(['status' => 'ok', 'message' => 'Skills saved successfully', 'skills' => $items]);
  }

  /**
   * POST /api/user-skills/{skill_id}/delete : removes one saved skill.
   */
  public function deleteUserSkill(Request $request, $skill_id) {
    $skill_id = (int) $skill_id;

    if ($this->currentUser()->isAuthenticated()) {
      $existing = $this->userSkillEntities([$skill_id]);
      if ($existing) {
        $this->entityTypeManager()->getStorage('user_skill')->delete($existing);
      }
    }
    elseif ($request->hasSession()) {
      $session = $request->getSession();
      $saved = $session->get(self::SESSION_KEY, []);
      unset($saved[$skill_id]);
      $session->set(self::SESSION_KEY, $saved);
    }

    return new JsonResponse(['status' => 'ok']);
  }

  /**
   * The current visitor's saved skills, keyed by skill id.
   *
   * @return array
   *   Skill id => ['experience' => int, 'unit' => string].
   */
  protected function savedSkills(Request $request) {
    if (!$this->currentUser()->isAuthenticated()) {
      // Don't start a session just to read an empty list.
      return $request->hasPreviousSession()
        ? $request->getSession()->get(self::SESSION_KEY, [])
        : [];
    }

    $saved = [];
    foreach ($this->userSkillEntities() as $entity) {
      $saved[(int) $entity->get('skill_id')->target_id] = [
        'experience' => (int) $entity->get('experience')->value,
        'unit' => $entity->get('unit')->value ?: 'years',
      ];
    }
    return $saved;
  }

  /**
   * Loads the current user's user_skill entities, optionally for some skills.
   */
  protected function userSkillEntities(?array $skill_ids = NULL) {
    $query = $this->entityTypeManager()->getStorage('user_skill')->getQuery()
      ->accessCheck(FALSE)
      ->condition('user_id', $this->currentUser()->id());
    if ($skill_ids !== NULL) {
      $query->condition('skill_id', $skill_ids, 'IN');
    }
    $ids = $query->execute();
    return $ids ? $this->entityTypeManager()->getStorage('user_skill')->loadMultiple($ids) : [];
  }

  /**
   * Loads skills by id in one query, keyed by id.
   */
  protected function loadSkills(array $ids) {
    return $ids ? $this->entityTypeManager()->getStorage('skill')->loadMultiple($ids) : [];
  }

  /**
   * A skill as the search results show it.
   */
  protected function skillData($skill) {
    return [
      'id' => $skill->id(),
      'name' => $skill->get('name')->value,
      'category' => $skill->get('category')->value ?: '',
    ];
  }

  /**
   * A saved skill with the visitor's experience and the level it gives.
   */
  protected function userSkillData($skill, int $experience, string $unit) {
    return $this->skillData($skill) + [
      'experience' => $experience,
      'unit' => $unit,
      'level' => $this->levelFor($experience, $unit),
      'saved' => TRUE,
    ];
  }

  protected function toMonths(int $experience, string $unit) {
    return $unit === 'years' ? $experience * 12 : $experience;
  }

  /**
   * Beginner < 1 year, intermediate < 3, advanced < 5, expert 5+.
   */
  protected function levelFor(int $experience, string $unit) {
    $months = $this->toMonths($experience, $unit);
    return match (TRUE) {
      $months < 12 => 'beginner',
      $months < 36 => 'intermediate',
      $months < 60 => 'advanced',
      default => 'expert',
    };
  }

}
