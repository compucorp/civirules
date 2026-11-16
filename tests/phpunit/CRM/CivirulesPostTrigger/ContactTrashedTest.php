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
 * Test CRM_CivirulesPostTrigger_ContactTrashed.
 *
 * @group headless
 */
class CRM_CivirulesPostTrigger_ContactTrashedTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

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
      ->addWhere('name', '=', 'trashed_contact')
      ->execute()->first()['id'];
    $actionTypeId = CiviRulesAction::get(FALSE)
      ->addWhere('name', '=', 'contact_tag_add')
      ->execute()->first()['id'];

    $this->tagId = Tag::create(FALSE)
      ->addValue('name', 'PHPUnit Trashed Tag ' . uniqid('', TRUE))
      ->addValue('used_for', ['civicrm_contact'])
      ->execute()->first()['id'];

    $this->ruleId = CiviRulesRule::create(FALSE)
      ->setValues([
        'label' => 'PHPUnit Contact Trashed Rule',
        'name' => 'phpunit_contact_trashed_rule_' . uniqid('', TRUE),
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

  private function createContact(string $firstName): int {
    $id = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', $firstName)
      ->addValue('last_name', 'PHPUnit')
      ->execute()->first()['id'];
    $this->createdContactIds[] = $id;
    return $id;
  }

  private function loadContactDao(int $contactId): CRM_Contact_DAO_Contact {
    $dao = new CRM_Contact_DAO_Contact();
    $dao->id = $contactId;
    $dao->find(TRUE);
    return $dao;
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

  private function newTrigger(): CRM_CivirulesPostTrigger_ContactTrashed {
    $trigger = new CRM_CivirulesPostTrigger_ContactTrashed();
    $trigger->setRuleId($this->ruleId);
    return $trigger;
  }

  public function testFiresRuleWhenObjectRefIsMarkedDeleted(): void {
    $contactId = $this->createContact('Trashed');
    $dao = $this->loadContactDao($contactId);
    $dao->is_deleted = 1;

    $this->newTrigger()->triggerTrigger('edit', 'Individual', $contactId, $dao, NULL);

    $this->assertTrue($this->hasTagApplied($contactId));
  }

  public function testDoesNotFireRuleWhenObjectRefIsNotMarkedDeleted(): void {
    $contactId = $this->createContact('NotTrashed');
    $dao = $this->loadContactDao($contactId);
    $dao->is_deleted = 0;

    $this->newTrigger()->triggerTrigger('edit', 'Individual', $contactId, $dao, NULL);

    $this->assertFalse($this->hasTagApplied($contactId));
  }

  public function testOnlyTagsTheContactThatWasActuallyTrashed(): void {
    $trashedContactId = $this->createContact('Trashed');
    $untouchedContactId = $this->createContact('Untouched');

    $dao = $this->loadContactDao($trashedContactId);
    $dao->is_deleted = 1;
    $this->newTrigger()->triggerTrigger('edit', 'Individual', $trashedContactId, $dao, NULL);

    $this->assertTrue($this->hasTagApplied($trashedContactId));
    $this->assertFalse($this->hasTagApplied($untouchedContactId));
  }

  public function testDoesNotFireTheActionAgainWhenTheRuleActionIsDisabled(): void {
    CiviRulesRuleAction::update(FALSE)
      ->addWhere('rule_id', '=', $this->ruleId)
      ->setValues(['is_active' => FALSE])
      ->execute();

    $contactId = $this->createContact('Trashed');
    $dao = $this->loadContactDao($contactId);
    $dao->is_deleted = 1;

    $this->newTrigger()->triggerTrigger('edit', 'Individual', $contactId, $dao, NULL);

    $this->assertFalse($this->hasTagApplied($contactId));
  }

  public function testApi4ContactDeleteWithTrashFiresRule(): void {
    $contactId = $this->createContact('Api4DeleteTrash');

    Contact::delete(FALSE)
      ->addWhere('id', '=', $contactId)
      ->execute();

    $this->assertTrue($this->hasTagApplied($contactId));
    $this->assertSame(1, $this->countRuleExecutions($contactId));
  }

  public function testApi4ContactDeleteFiresRuleWhenPreHookSavesContact(): void {
    $contactId = $this->createContact('Api4DeleteTouched');
    // Another extension saving the contact while it is being trashed must not
    // be mistaken for the save that trashed it.
    $listener = function ($event) use ($contactId) {
      if ($event->action === 'edit' && $event->id == $contactId && !empty($event->params['is_deleted'])) {
        $dao = new CRM_Contact_DAO_Contact();
        $dao->id = $contactId;
        $dao->nick_name = 'Touched';
        $dao->save();
      }
    };
    \Civi::dispatcher()->addListener('hook_civicrm_pre', $listener, -100);
    try {
      Contact::delete(FALSE)
        ->addWhere('id', '=', $contactId)
        ->execute();
    }
    finally {
      \Civi::dispatcher()->removeListener('hook_civicrm_pre', $listener);
    }

    $this->assertSame(1, $this->countRuleExecutions($contactId));
  }

  public function testApi4ContactUpdateIsDeletedFiresRule(): void {
    $contactId = $this->createContact('Api4UpdateTrash');

    Contact::update(FALSE)
      ->addWhere('id', '=', $contactId)
      ->addValue('is_deleted', TRUE)
      ->execute();

    $this->assertTrue($this->hasTagApplied($contactId));
    $this->assertSame(1, $this->countRuleExecutions($contactId));
  }

  public function testApi4ContactUpdateWithoutTrashingDoesNotFireRule(): void {
    $contactId = $this->createContact('Api4NormalEdit');

    Contact::update(FALSE)
      ->addWhere('id', '=', $contactId)
      ->addValue('first_name', 'StillActive')
      ->execute();

    $this->assertFalse($this->hasTagApplied($contactId));
  }

  public function testApi4EditingAlreadyTrashedContactDoesNotFireRuleAgain(): void {
    $contactId = $this->createContact('AlreadyTrashed');

    Contact::delete(FALSE)
      ->addWhere('id', '=', $contactId)
      ->execute();
    $this->assertTrue($this->hasTagApplied($contactId));

    // Remove the tag, then edit the already-trashed contact.
    EntityTag::delete(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_contact')
      ->addWhere('entity_id', '=', $contactId)
      ->addWhere('tag_id', '=', $this->tagId)
      ->execute();

    Contact::update(FALSE)
      ->addWhere('id', '=', $contactId)
      ->addValue('first_name', 'StillTrashed')
      ->execute();

    $this->assertFalse($this->hasTagApplied($contactId));
  }

}
