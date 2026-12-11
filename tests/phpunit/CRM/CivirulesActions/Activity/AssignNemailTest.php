<?php

use Civi\Api4\Activity;
use Civi\Api4\Contact;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\HookInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test CRM_CivirulesActions_Activity_AssignNemail.
 *
 * @group headless
 */
class CRM_CivirulesActions_Activity_AssignNemailTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, HookInterface, TransactionalInterface {

  private int $targetContactId;

  private int $assigneeContactId;

  private int $activityId;

  /**
   * Recipients of mail sent during the test; the mail itself is aborted.
   *
   * @var string[]
   */
  private array $mailRecipients = [];

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $this->targetContactId = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Target')
      ->addValue('last_name', 'PHPUnit')
      ->execute()->first()['id'];
    $this->assigneeContactId = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Assignee')
      ->addValue('last_name', 'PHPUnit')
      ->addChain('email', \Civi\Api4\Email::create(FALSE)
        ->addValue('contact_id', '$id')
        ->addValue('email', 'assignee@example.org')
      )
      ->execute()->first()['id'];
    $this->activityId = Activity::create(FALSE)
      ->addValue('activity_type_id:name', 'Meeting')
      ->addValue('subject', 'AssignNemail PHPUnit')
      ->addValue('source_contact_id', $this->targetContactId)
      ->addValue('target_contact_id', [$this->targetContactId])
      ->execute()->first()['id'];
  }

  public function hook_civicrm_alterMailParams(&$params, $context): void {
    // The hook also runs once per message with $context 'messageTemplate'.
    if ($context !== 'singleEmail') {
      return;
    }
    $this->mailRecipients[] = $params['toEmail'];
    $params['abortMailSend'] = TRUE;
  }

  private function runAction(array $actionParams): void {
    $activity = Activity::get(FALSE)
      ->addWhere('id', '=', $this->activityId)
      ->execute()->first();
    $triggerData = new CRM_Civirules_TriggerData_Post('Activity', $this->activityId, $activity);
    $triggerData->setContactId($this->targetContactId);

    $action = new CRM_CivirulesActions_Activity_AssignNemail();
    $actionParams += [
      'use_contact_trigger' => '0',
      'assignee_contact_id' => [(string) $this->assigneeContactId],
    ];
    $action->setRuleActionData(['action_params' => $actionParams]);
    $action->processAction($triggerData);
  }

  private function getAssigneeIds(): array {
    return Activity::get(FALSE)
      ->addSelect('assignee_contact_id')
      ->addWhere('id', '=', $this->activityId)
      ->execute()->first()['assignee_contact_id'];
  }

  /**
   * @see https://lab.civicrm.org/extensions/civirules/-/issues/277
   */
  public function testDoesNotEmailAssigneeWhenSendEmailIsNo(): void {
    $this->runAction(['send_email' => '0']);

    $this->assertSame([$this->assigneeContactId], $this->getAssigneeIds());
    $this->assertSame([], $this->mailRecipients);
  }

  public function testEmailsAssigneeWhenSendEmailIsYes(): void {
    $this->runAction(['send_email' => '1']);

    $this->assertSame([$this->assigneeContactId], $this->getAssigneeIds());
    $this->assertSame(['assignee@example.org'], $this->mailRecipients);
  }

  /**
   * Rule actions configured before the option existed have no send_email key
   * and have always emailed.
   */
  public function testEmailsAssigneeWhenSendEmailIsNotSaved(): void {
    $this->runAction([]);

    $this->assertSame([$this->assigneeContactId], $this->getAssigneeIds());
    $this->assertSame(['assignee@example.org'], $this->mailRecipients);
  }

}
