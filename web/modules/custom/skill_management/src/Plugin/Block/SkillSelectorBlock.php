<?php

namespace Drupal\skill_management\Plugin\Block;

use Drupal\Core\Block\BlockBase;

/**
 * Provides a Skill Selector block.
 *
 * @Block(
 *   id = "skill_selector_block",
 *   admin_label = @Translation("Skill Selector")
 * )
 */
class SkillSelectorBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    // The markup is the same for every visitor: the app asks the API for the
    // current visitor's skills, so the block can be cached for everyone.
    return [
      '#markup' => '<div id="skill-selector-root"></div>',
      '#attached' => ['library' => ['skill_management/skill_selector']],
    ];
  }

}
