<?php

use Civi\Api4\CaseType;
use Civi\Api4\CiviCase;
use Civi\Api4\CiviRulesAction;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleAction;
use Civi\Api4\CiviRulesRuleLog;
use Civi\Api4\CiviRulesTrigger;
use Civi\Api4\Contact;
use Civi\Api4\EntityTag;
use Civi\Api4\Relationship;
use Civi\Api4\RelationshipType;
use Civi\Api4\Tag;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;

/**
 * "Case is deleted" and "Case is trashed" triggers.
 *
 * Not transactional: CiviRules runs post triggers after the outermost
 * transaction commits.
 *
 * @group headless
 */
class CRM_CivirulesPostTrigger_CaseDeletedTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  private int $tagId;

  private int $caseTypeId;

  private int $relationshipTypeId;

  /**
   * @var int[]
   */
  private array $ruleIds = [];

  /**
   * @var int[]
   */
  private array $contactIds = [];

  /**
   * @var int[]
   */
  private array $caseIds = [];

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    CRM_Core_BAO_ConfigSetting::enableComponent('CiviCase');
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];

    $this->tagId = Tag::create(FALSE)
      ->addValue('name', 'PHPUnit Case Tag ' . uniqid('', TRUE))
      ->addValue('used_for', ['civicrm_contact'])
      ->execute()->first()['id'];

    $this->relationshipTypeId = RelationshipType::create(FALSE)
      ->setValues([
        'name_a_b' => 'phpunit_case_worker_is_' . uniqid(),
        'name_b_a' => 'phpunit_case_worker_for_' . uniqid(),
        'contact_type_a' => 'Individual',
        'contact_type_b' => 'Individual',
      ])
      ->execute()->first()['id'];

    // APIv3: only CaseType BAO add() converts a definition array to XML, and
    // creating a case needs a definition with a timeline.
    $this->caseTypeId = (int) civicrm_api3('CaseType', 'create', [
      'name' => 'phpunit_case_type_' . uniqid(),
      'title' => 'PHPUnit case type',
      'definition' => [
        'activityTypes' => [['name' => 'Open Case', 'max_instances' => 1]],
        'activitySets' => [
          [
            'name' => 'standard_timeline',
            'label' => 'Standard Timeline',
            'timeline' => 1,
            'activityTypes' => [['name' => 'Open Case', 'status' => 'Completed']],
          ],
        ],
      ],
    ])['id'];
  }

  public function tearDown(): void {
    if ($this->caseIds) {
      CiviCase::delete(FALSE)
        ->addWhere('id', 'IN', $this->caseIds)
        ->execute();
    }
    if ($this->ruleIds) {
      CiviRulesRule::delete(FALSE)
        ->addWhere('id', 'IN', $this->ruleIds)
        ->execute();
    }
    if ($this->contactIds) {
      Contact::delete(FALSE)
        ->addWhere('id', 'IN', $this->contactIds)
        ->setUseTrash(FALSE)
        ->execute();
    }
    CaseType::delete(FALSE)->addWhere('id', '=', $this->caseTypeId)->execute();
    RelationshipType::delete(FALSE)->addWhere('id', '=', $this->relationshipTypeId)->execute();
    Tag::delete(FALSE)->addWhere('id', '=', $this->tagId)->execute();
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];
    parent::tearDown();
  }

  private function createRule(string $triggerName): int {
    $triggerTypeId = CiviRulesTrigger::get(FALSE)
      ->addWhere('name', '=', $triggerName)
      ->execute()->single()['id'];
    $ruleId = CiviRulesRule::create(FALSE)
      ->setValues([
        'label' => 'PHPUnit ' . $triggerName,
        'name' => 'phpunit_' . $triggerName . '_' . uniqid('', TRUE),
        'trigger_id' => $triggerTypeId,
        'is_active' => TRUE,
      ])
      ->execute()->first()['id'];
    CiviRulesRuleAction::create(FALSE)
      ->setValues([
        'rule_id' => $ruleId,
        'action_id' => CiviRulesAction::get(FALSE)->addWhere('name', '=', 'contact_tag_add')->execute()->single()['id'],
        'action_params' => ['tag_id' => [$this->tagId]],
        'is_active' => TRUE,
      ])
      ->execute();
    $this->ruleIds[] = $ruleId;
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];
    return $ruleId;
  }

  private function createContact(string $firstName): int {
    $id = Contact::create(FALSE)
      ->setValues(['contact_type' => 'Individual', 'first_name' => $firstName, 'last_name' => 'PHPUnit'])
      ->execute()->first()['id'];
    $this->contactIds[] = $id;
    return $id;
  }

  private function createCase(int $clientId): int {
    $id = CiviCase::create(FALSE)
      ->setValues([
        'case_type_id' => $this->caseTypeId,
        'contact_id' => [$clientId],
        'creator_id' => $clientId,
        'subject' => 'PHPUnit case',
        'status_id:name' => 'Open',
      ])
      ->execute()->first()['id'];
    $this->caseIds[] = $id;
    return $id;
  }

  private function addCaseRole(int $caseId, int $clientId, int $roleContactId): void {
    Relationship::create(FALSE)
      ->setValues([
        'contact_id_a' => $clientId,
        'contact_id_b' => $roleContactId,
        'relationship_type_id' => $this->relationshipTypeId,
        'case_id' => $caseId,
      ])
      ->execute();
  }

  private function hasTag(int $contactId): bool {
    return (bool) EntityTag::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_contact')
      ->addWhere('entity_id', '=', $contactId)
      ->addWhere('tag_id', '=', $this->tagId)
      ->execute()
      ->count();
  }

  private function countRuleExecutions(int $ruleId, int $contactId): int {
    return CiviRulesRuleLog::get(FALSE)
      ->addWhere('rule_id', '=', $ruleId)
      ->addWhere('contact_id', '=', $contactId)
      ->execute()
      ->count();
  }

  public function testPermanentDeleteFiresDeletedRuleForClientAndRole(): void {
    $ruleId = $this->createRule('deleted_case');
    $clientId = $this->createContact('Client');
    $roleId = $this->createContact('Role');
    $otherClientId = $this->createContact('OtherClient');
    $caseId = $this->createCase($clientId);
    $this->addCaseRole($caseId, $clientId, $roleId);
    $this->createCase($otherClientId);

    CiviCase::delete(FALSE)->addWhere('id', '=', $caseId)->execute();

    $this->assertSame(0, CiviCase::get(FALSE)->addWhere('id', '=', $caseId)->execute()->count());
    $this->assertSame(1, $this->countRuleExecutions($ruleId, $clientId));
    $this->assertTrue($this->hasTag($clientId));
    $this->assertSame(1, $this->countRuleExecutions($ruleId, $roleId));
    $this->assertTrue($this->hasTag($roleId));
    $this->assertFalse($this->hasTag($otherClientId));
  }

  public function testMoveToTrashFiresTrashedRuleNotDeletedRule(): void {
    $trashedRuleId = $this->createRule('trashed_case');
    $deletedRuleId = $this->createRule('deleted_case');
    $clientId = $this->createContact('Client');
    $caseId = $this->createCase($clientId);

    // What "Delete" on the case form does.
    CRM_Case_BAO_Case::deleteCase($caseId, TRUE);

    $this->assertSame(1, $this->countRuleExecutions($trashedRuleId, $clientId));
    $this->assertSame(0, $this->countRuleExecutions($deletedRuleId, $clientId));
    $this->assertTrue($this->hasTag($clientId));
  }

  public function testTrashedRuleIgnoresEditsThatDoNotTrash(): void {
    $ruleId = $this->createRule('trashed_case');
    $clientId = $this->createContact('Client');
    $caseId = $this->createCase($clientId);

    CiviCase::update(FALSE)
      ->addWhere('id', '=', $caseId)
      ->addValue('subject', 'Still open')
      ->execute();
    $this->assertSame(0, $this->countRuleExecutions($ruleId, $clientId));

    CRM_Case_BAO_Case::deleteCase($caseId, TRUE);
    CiviCase::update(FALSE)
      ->addWhere('id', '=', $caseId)
      ->addValue('subject', 'Edited in the trash')
      ->execute();
    $this->assertSame(1, $this->countRuleExecutions($ruleId, $clientId));
  }

}
