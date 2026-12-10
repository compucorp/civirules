<?php

use Civi\Api4\CiviRulesAction;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Delayed actions are released at the right moment when PHP and the database
 * session use different time zones (e.g. per-site time zones on a multisite).
 *
 * @group headless
 */
class CRM_Civirules_DelayedActionTimeZoneTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  private string $originalPhpTimeZone;

  private string $originalDbTimeZone;

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $this->originalPhpTimeZone = date_default_timezone_get();
    $this->originalDbTimeZone = CRM_Core_DAO::singleValueQuery('SELECT @@time_zone');
    CRM_Core_DAO::executeQuery('DELETE FROM civicrm_queue_item WHERE queue_name = %1', [
      1 => [CRM_Civirules_Engine::QUEUE_NAME, 'String'],
    ]);
    date_default_timezone_set('America/New_York');
    CRM_Core_DAO::executeQuery("SET time_zone = '+00:00'");
  }

  public function tearDown(): void {
    date_default_timezone_set($this->originalPhpTimeZone);
    CRM_Core_DAO::executeQuery('SET time_zone = %1', [1 => [$this->originalDbTimeZone, 'String']]);
    parent::tearDown();
  }

  private function getQueue(): CRM_Queue_Queue_Civirules {
    return CRM_Queue_Service::singleton()->create([
      'type' => 'Civirules',
      'name' => CRM_Civirules_Engine::QUEUE_NAME,
      'reset' => FALSE,
    ]);
  }

  private function newActionEngine(): CRM_Civirules_ActionEngine_RuleActionEngine {
    $actionId = CiviRulesAction::get(FALSE)
      ->addWhere('name', '=', 'contact_tag_add')
      ->execute()->single()['id'];
    return new CRM_Civirules_ActionEngine_RuleActionEngine(
      ['id' => 0, 'rule_id' => 0, 'action_id' => $actionId, 'action_params' => ['tag_id' => [1]]],
      new CRM_Civirules_TriggerData_Post('Contact', 1, ['id' => 1])
    );
  }

  /**
   * @return int[]
   */
  private function getQueuedReleaseTimes(): array {
    $dao = CRM_Core_DAO::executeQuery('SELECT UNIX_TIMESTAMP(release_time) AS release_epoch FROM civicrm_queue_item WHERE queue_name = %1 ORDER BY id', [
      1 => [CRM_Civirules_Engine::QUEUE_NAME, 'String'],
    ]);
    $times = [];
    while ($dao->fetch()) {
      $times[] = (int) $dao->release_epoch;
    }
    return $times;
  }

  public function testDelayedActionIsNotReleasedBeforeItsDelay(): void {
    $delayTo = new DateTime('+1 hour');

    CRM_Civirules_Engine::delayAction($delayTo, $this->newActionEngine());

    $this->assertSame([$delayTo->getTimestamp()], $this->getQueuedReleaseTimes());
    $this->assertSame(0, (int) $this->getQueue()->numberOfItems());
  }

  public function testDelayedActionIsReleasedOnceItsDelayHasPassed(): void {
    $delayTo = new DateTime('-1 minute');

    CRM_Civirules_Engine::delayAction($delayTo, $this->newActionEngine());

    $this->assertSame([$delayTo->getTimestamp()], $this->getQueuedReleaseTimes());
    $this->assertSame(1, (int) $this->getQueue()->numberOfItems());
  }

  public function testClaimedItemIsLeasedForTheLeaseTime(): void {
    $queue = $this->getQueue();
    $queue->createItem(['phpunit' => TRUE]);

    $before = CRM_Utils_Time::time();
    $this->assertNotEmpty($queue->claimItem(600));
    $after = CRM_Utils_Time::time();

    [$releaseEpoch] = $this->getQueuedReleaseTimes();
    $this->assertGreaterThanOrEqual($before + 600, $releaseEpoch);
    $this->assertLessThanOrEqual($after + 600, $releaseEpoch);
  }

}
