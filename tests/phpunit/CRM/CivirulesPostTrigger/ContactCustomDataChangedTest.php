<?php

use Civi\Api4\Contact;
use Civi\Api4\CustomField;
use Civi\Api4\CustomGroup;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleLog;
use Civi\Api4\CiviRulesTrigger;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;

/**
 * One save of a contact runs each rule once, however many custom groups it
 * changes.
 *
 * Not transactional: the rules run after the transaction commits, and custom
 * groups are DDL.
 *
 * @group headless
 */
class CRM_CivirulesPostTrigger_ContactCustomDataChangedTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  /**
   * Custom group name => field ID.
   *
   * @var int[]
   */
  private array $fieldIds = [];

  /**
   * @var int[]
   */
  private array $ruleIds = [];

  /**
   * @var int[]
   */
  private array $contactIds = [];

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    foreach (['phpunit_crcdc_one', 'phpunit_crcdc_two'] as $groupName) {
      CustomGroup::create(FALSE)
        ->setValues(['name' => $groupName, 'title' => $groupName, 'extends' => 'Individual'])
        ->execute();
      $this->fieldIds[$groupName] = CustomField::create(FALSE)
        ->setValues([
          'custom_group_id:name' => $groupName,
          'name' => 'field',
          'label' => 'Field',
          'data_type' => 'String',
          'html_type' => 'Text',
        ])
        ->execute()->first()['id'];
    }
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];
  }

  public function tearDown(): void {
    if ($this->ruleIds) {
      CiviRulesRule::delete(FALSE)->addWhere('id', 'IN', $this->ruleIds)->execute();
    }
    if ($this->contactIds) {
      Contact::delete(FALSE)->addWhere('id', 'IN', $this->contactIds)->setUseTrash(FALSE)->execute();
    }
    CustomGroup::delete(FALSE)->addWhere('name', 'IN', array_merge(array_keys($this->fieldIds), ['phpunit_crcdc_multi']))->execute();
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];
    parent::tearDown();
  }

  private function createRule(string $triggerName): int {
    $ruleId = CiviRulesRule::create(FALSE)
      ->setValues([
        'label' => 'PHPUnit ' . $triggerName,
        'name' => 'phpunit_' . $triggerName . '_' . uniqid('', TRUE),
        'trigger_id' => CiviRulesTrigger::get(FALSE)->addWhere('name', '=', $triggerName)->execute()->single()['id'],
        'is_active' => TRUE,
      ])
      ->execute()->first()['id'];
    // No actions needed: the rule log records each run.
    $this->ruleIds[] = $ruleId;
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];
    return $ruleId;
  }

  private function createContact(): int {
    $id = Contact::create(FALSE)
      ->setValues(['contact_type' => 'Individual', 'first_name' => 'Custom', 'last_name' => 'PHPUnit'])
      ->execute()->first()['id'];
    $this->contactIds[] = $id;
    return $id;
  }

  private function countRuns(int $ruleId, int $contactId): int {
    return CiviRulesRuleLog::get(FALSE)
      ->addWhere('rule_id', '=', $ruleId)
      ->addWhere('contact_id', '=', $contactId)
      ->execute()
      ->count();
  }

  public function testContactSaveChangingTwoCustomGroupsRunsChangedRuleOnce(): void {
    $ruleId = $this->createRule('changed_contact');
    $contactId = $this->createContact();
    $otherContactId = $this->createContact();

    Contact::update(FALSE)
      ->addWhere('id', '=', $contactId)
      ->setValues([
        'first_name' => 'Changed',
        'phpunit_crcdc_one.field' => 'a',
        'phpunit_crcdc_two.field' => 'b',
      ])
      ->execute();

    $this->assertSame(1, $this->countRuns($ruleId, $contactId));
    $this->assertSame(0, $this->countRuns($ruleId, $otherContactId));
  }

  public function testContactSaveChangingTwoCustomGroupsRunsCustomDataRuleOnce(): void {
    $ruleId = $this->createRule('changed_contact_custom_data');
    $contactId = $this->createContact();

    Contact::update(FALSE)
      ->addWhere('id', '=', $contactId)
      ->setValues([
        'phpunit_crcdc_one.field' => 'a',
        'phpunit_crcdc_two.field' => 'b',
      ])
      ->execute();

    $this->assertSame(1, $this->countRuns($ruleId, $contactId));
  }

  public function testCustomDataSavedWithoutContactSaveRunsChangedRuleOnce(): void {
    $ruleId = $this->createRule('changed_contact');
    $contactId = $this->createContact();

    // Writes only the custom value tables: no contact save, so no post trigger.
    civicrm_api3('CustomValue', 'create', [
      'entity_id' => $contactId,
      'custom_' . $this->fieldIds['phpunit_crcdc_one'] => 'a',
      'custom_' . $this->fieldIds['phpunit_crcdc_two'] => 'b',
    ]);

    $this->assertSame(1, $this->countRuns($ruleId, $contactId));
  }

  public function testEachRecordOfAMultiRecordGroupRunsCustomDataRule(): void {
    CustomGroup::create(FALSE)
      ->setValues(['name' => 'phpunit_crcdc_multi', 'title' => 'phpunit_crcdc_multi', 'extends' => 'Individual', 'is_multiple' => TRUE, 'style' => 'Tab with table'])
      ->execute();
    $fieldId = CustomField::create(FALSE)
      ->setValues([
        'custom_group_id:name' => 'phpunit_crcdc_multi',
        'name' => 'field',
        'label' => 'Field',
        'data_type' => 'String',
        'html_type' => 'Text',
      ])
      ->execute()->first()['id'];
    $ruleId = $this->createRule('changed_contact_custom_data');
    $contactId = $this->createContact();

    civicrm_api3('CustomValue', 'create', [
      'entity_id' => $contactId,
      "custom_{$fieldId}:-1" => 'first',
      "custom_{$fieldId}:-2" => 'second',
    ]);

    $this->assertSame(2, $this->countRuns($ruleId, $contactId));
  }

  public function testEachSaveRunsTheRule(): void {
    $ruleId = $this->createRule('changed_contact');
    $contactId = $this->createContact();

    foreach (['a', 'b'] as $value) {
      Contact::update(FALSE)
        ->addWhere('id', '=', $contactId)
        ->addValue('phpunit_crcdc_one.field', $value)
        ->execute();
    }

    $this->assertSame(2, $this->countRuns($ruleId, $contactId));
  }

}
