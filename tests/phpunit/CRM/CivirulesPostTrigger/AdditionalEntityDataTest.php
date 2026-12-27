<?php

use Civi\Api4\Contact;
use Civi\Api4\Contribution;
use Civi\Api4\ContributionSoft;
use Civi\Api4\Event;
use Civi\Api4\Membership;
use Civi\Api4\MembershipType;
use Civi\Api4\Participant;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\Invasive;
use Civi\Test\TransactionalInterface;

/**
 * Additional entities that triggers load from the database are keyed by
 * field name, as the triggering entity is, so conditions find their fields.
 *
 * @group headless
 */
class CRM_CivirulesPostTrigger_AdditionalEntityDataTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  private int $contactId;

  private int $contributionId;

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $this->contactId = Contact::create(FALSE)
      ->addValue('first_name', 'Test')
      ->addValue('source', 'Contact source')
      ->execute()->single()['id'];
    $this->contributionId = Contribution::create(FALSE)
      ->addValue('contact_id', $this->contactId)
      ->addValue('financial_type_id:name', 'Donation')
      ->addValue('total_amount', 10)
      ->addValue('source', 'Contribution source')
      ->execute()->single()['id'];
  }

  public function tearDown(): void {
    Invasive::set(['CRM_Civirules_Utils_ContributionTrigger', 'participantId'], NULL);
    parent::tearDown();
  }

  private function getTrigger(string $class): CRM_Civirules_Trigger_Post {
    $trigger = new $class();
    // The trigger data reads the rule ID for its log messages only.
    $trigger->setRuleId(0);
    return $trigger;
  }

  private function createParticipant(): array {
    $eventId = Event::create(FALSE)
      ->addValue('title', 'Test event')
      ->addValue('event_type_id:name', 'Conference')
      ->addValue('start_date', '2030-01-01 10:00:00')
      ->execute()->single()['id'];
    return Participant::create(FALSE)
      ->addValue('contact_id', $this->contactId)
      ->addValue('event_id', $eventId)
      ->addValue('status_id:name', 'Registered')
      ->addValue('role_id:name', ['Attendee'])
      ->addValue('source', 'Participant source')
      ->addValue('register_date', '2024-05-01 10:00:00')
      ->execute()->single();
  }

  private function registeredAfter(string $date, CRM_Civirules_TriggerData_TriggerData $triggerData): bool {
    $condition = new CRM_CivirulesConditions_Generic_Date();
    $params = [
      'date_select' => 'Participant::participant_register_date',
      'operator' => 1,
      'compare_type' => 'fixed',
      'activity_compare_date' => $date,
    ];
    $condition->setRuleConditionData(['condition_params' => serialize($params)]);
    return $condition->isConditionValid($triggerData);
  }

  private function isFirstContribution(CRM_Civirules_TriggerData_TriggerData $triggerData): bool {
    return (bool) (new CRM_CivirulesConditions_Contribution_FirstContribution())->isConditionValid($triggerData);
  }

  private function contributionSourceIs(string $value, CRM_Civirules_TriggerData_TriggerData $triggerData): bool {
    $condition = new CRM_CivirulesConditions_FieldValueComparison();
    $params = [
      'entity' => 'Contribution',
      'field' => 'source',
      'operator' => '=',
      'value' => $value,
      'multi_value' => [],
    ];
    $condition->setRuleConditionData(['condition_params' => serialize($params)]);
    return $condition->isConditionValid($triggerData);
  }

  /**
   * Field Value Comparison, the condition the issue was reported against,
   * finds a core field of the soft credit's contribution.
   */
  public function testContributionSoftProvidesContributionFields(): void {
    $softId = ContributionSoft::create(FALSE)
      ->addValue('contribution_id', $this->contributionId)
      ->addValue('contact_id', $this->contactId)
      ->addValue('amount', 10)
      ->execute()->single()['id'];
    $triggerData = Invasive::call([$this->getTrigger('CRM_CivirulesPostTrigger_ContributionSoft'), 'getTriggerDataFromPost'], [
      'create', 'ContributionSoft', $softId, ['id' => $softId, 'contribution_id' => $this->contributionId],
    ]);

    $this->assertTrue($this->contributionSourceIs('Contribution source', $triggerData));
    $this->assertFalse($this->contributionSourceIs('Other source', $triggerData));
  }

  public function testMembershipPaymentProvidesFieldNames(): void {
    $orgId = Contact::create(FALSE)
      ->addValue('contact_type', 'Organization')
      ->addValue('organization_name', 'Test organization')
      ->execute()->single()['id'];
    $membershipTypeId = MembershipType::create(FALSE)
      ->addValue('name', 'Test membership type')
      ->addValue('member_of_contact_id', $orgId)
      ->addValue('financial_type_id:name', 'Member Dues')
      ->addValue('duration_unit', 'year')
      ->addValue('duration_interval', 1)
      ->addValue('period_type', 'rolling')
      ->execute()->single()['id'];
    $membershipId = Membership::create(FALSE)
      ->addValue('contact_id', $this->contactId)
      ->addValue('membership_type_id', $membershipTypeId)
      ->addValue('source', 'Membership source')
      ->execute()->single()['id'];
    $triggerData = new CRM_Civirules_TriggerData_Post('MembershipPayment', 1, [
      'id' => 1,
      'membership_id' => $membershipId,
      'contribution_id' => $this->contributionId,
    ]);
    $this->getTrigger('CRM_CivirulesPostTrigger_MembershipPayment')->alterTriggerData($triggerData);

    $this->assertSame('Membership source', $triggerData->getEntityData('Membership')['source'] ?? NULL);
    $this->assertSame('Contact source', $triggerData->getEntityData('Contact')['source'] ?? NULL);
    $this->assertSame('Contribution source', $triggerData->getEntityData('Contribution')['source'] ?? NULL);
    $this->assertTrue($this->isFirstContribution($triggerData));
  }

  public function testParticipantPaymentProvidesFieldNames(): void {
    $participant = $this->createParticipant();
    $triggerData = new CRM_Civirules_TriggerData_Post('ParticipantPayment', 1, [
      'id' => 1,
      'participant_id' => $participant['id'],
      'contribution_id' => $this->contributionId,
    ]);
    $this->getTrigger('CRM_CivirulesPostTrigger_ParticipantPayment')->alterTriggerData($triggerData);

    $participantData = $triggerData->getEntityData('Participant');
    $this->assertSame('Participant source', $participantData['source'] ?? NULL);
    $this->assertSame($participant['status_id'], $participantData['status_id'] ?? NULL);
    $this->assertSame($participant['role_id'], $participantData['role_id'] ?? NULL);
    $this->assertTrue($this->registeredAfter('2020-01-01', $triggerData));
    $this->assertFalse($this->registeredAfter('2099-01-01', $triggerData));
    $this->assertSame('Contact source', $triggerData->getEntityData('Contact')['source'] ?? NULL);
    $this->assertSame('Contribution source', $triggerData->getEntityData('Contribution')['source'] ?? NULL);
    $this->assertTrue($this->isFirstContribution($triggerData));

    Contribution::create(FALSE)
      ->addValue('contact_id', $this->contactId)
      ->addValue('financial_type_id:name', 'Donation')
      ->addValue('total_amount', 10)
      ->execute();
    $this->assertFalse($this->isFirstContribution($triggerData));
  }

  public function testContributionProvidesFieldNames(): void {
    $participant = $this->createParticipant();
    Invasive::set(['CRM_Civirules_Utils_ContributionTrigger', 'participantId'], $participant['id']);
    // Post hook data after an online payment lacks contact_id and financial_type_id.
    $triggerData = new CRM_Civirules_TriggerData_Post('Contribution', $this->contributionId, ['id' => $this->contributionId]);
    $this->getTrigger('CRM_CivirulesPostTrigger_Contribution')->alterTriggerData($triggerData);

    $this->assertSame('Contribution source', $triggerData->getEntityData('Contribution')['source'] ?? NULL);
    $this->assertSame('Participant source', $triggerData->getEntityData('Participant')['source'] ?? NULL);
    $this->assertTrue($this->registeredAfter('2020-01-01', $triggerData));
    $this->assertFalse($this->registeredAfter('2099-01-01', $triggerData));
  }

}
