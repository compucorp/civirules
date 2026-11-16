<?php

use Civi\Api4\CiviRulesAction;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleAction;
use Civi\Api4\CiviRulesRuleLog;
use Civi\Api4\CiviRulesTrigger;
use Civi\Api4\Contact;
use Civi\Api4\EntityTag;
use Civi\Api4\Tag;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;

/**
 * Test CRM_CivirulesPostTrigger_ContactRestored.
 *
 * @group headless
 */
class CRM_CivirulesPostTrigger_ContactRestoredTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  private int $ruleId;

  private int $tagId;

  /**
   * @var int[]
   */
  private array $createdContactIds = [];

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];

    $triggerTypeId = CiviRulesTrigger::get(FALSE)
      ->addWhere('name', '=', 'restored_contact')
      ->execute()->first()['id'];
    $actionTypeId = CiviRulesAction::get(FALSE)
      ->addWhere('name', '=', 'contact_tag_add')
      ->execute()->first()['id'];

    $this->tagId = Tag::create(FALSE)
      ->addValue('name', 'PHPUnit Restored Tag ' . uniqid('', TRUE))
      ->addValue('used_for', ['civicrm_contact'])
      ->execute()->first()['id'];

    $this->ruleId = CiviRulesRule::create(FALSE)
      ->setValues([
        'label' => 'PHPUnit Contact Restored Rule',
        'name' => 'phpunit_contact_restored_rule_' . uniqid('', TRUE),
        'trigger_id' => $triggerTypeId,
        'is_active' => TRUE,
      ])
      ->execute()->first()['id'];

    CiviRulesRuleAction::create(FALSE)
      ->setValues([
        'rule_id' => $this->ruleId,
        'action_id' => $actionTypeId,
        'action_params' => ['tag_id' => [$this->tagId]],
        'is_active' => TRUE,
      ])
      ->execute();
  }

  public function tearDown(): void {
    if ($this->createdContactIds) {
      Contact::delete(FALSE)
        ->addWhere('id', 'IN', $this->createdContactIds)
        ->setUseTrash(FALSE)
        ->execute();
    }
    if (!empty($this->ruleId)) {
      CiviRulesRule::delete(FALSE)
        ->addWhere('id', '=', $this->ruleId)
        ->execute();
    }
    if (!empty($this->tagId)) {
      Tag::delete(FALSE)
        ->addWhere('id', '=', $this->tagId)
        ->execute();
    }
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];
    parent::tearDown();
  }

  private function createContact(string $firstName, bool $isDeleted = FALSE): int {
    $id = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', $firstName)
      ->addValue('last_name', 'PHPUnit')
      ->addValue('is_deleted', $isDeleted)
      ->execute()->first()['id'];
    $this->createdContactIds[] = $id;
    return $id;
  }

  private function hasTagApplied(int $contactId): bool {
    return (bool) EntityTag::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_contact')
      ->addWhere('entity_id', '=', $contactId)
      ->addWhere('tag_id', '=', $this->tagId)
      ->execute()
      ->count();
  }

  private function countRuleExecutions(int $contactId): int {
    return CiviRulesRuleLog::get(FALSE)
      ->addWhere('rule_id', '=', $this->ruleId)
      ->addWhere('contact_id', '=', $contactId)
      ->execute()
      ->count();
  }

  public function testApi4ContactRestoreFiresRule(): void {
    $contactId = $this->createContact('ToRestore', TRUE);

    Contact::update(FALSE)
      ->addWhere('id', '=', $contactId)
      ->addValue('is_deleted', FALSE)
      ->execute();

    $this->assertTrue($this->hasTagApplied($contactId));
    $this->assertSame(1, $this->countRuleExecutions($contactId));
  }

  public function testApi4ContactUpdateWithoutRestoringDoesNotFireRule(): void {
    $contactId = $this->createContact('ActiveEdit', FALSE);

    Contact::update(FALSE)
      ->addWhere('id', '=', $contactId)
      ->addValue('first_name', 'UpdatedName')
      ->execute();

    $this->assertFalse($this->hasTagApplied($contactId));
  }

  public function testApi4TrashingContactDoesNotFireRestoredRule(): void {
    $contactId = $this->createContact('TrashNotRestore', FALSE);

    Contact::delete(FALSE)
      ->addWhere('id', '=', $contactId)
      ->execute();

    $this->assertFalse($this->hasTagApplied($contactId));
  }

  public function testApi4EditingTrashedContactWithoutRestoringDoesNotFireRule(): void {
    $contactId = $this->createContact('StillTrashed', TRUE);

    Contact::update(FALSE)
      ->addWhere('id', '=', $contactId)
      ->addValue('first_name', 'StillInTrash')
      ->execute();

    $this->assertFalse($this->hasTagApplied($contactId));
  }

}
