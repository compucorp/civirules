<?php

use Civi\Api4\Afform;
use Civi\Api4\CiviRulesAction;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleAction;
use Civi\Api4\CiviRulesTrigger;
use Civi\Api4\Contact;
use Civi\Api4\EntityTag;
use Civi\Api4\Tag;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;

/**
 * Test CRM_CivirulesPostTrigger_AfformSubmission.
 *
 * Not transactional: Afform::create writes the form to a file.
 *
 * @group headless
 */
class CRM_CivirulesPostTrigger_AfformSubmissionTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  private string $formName;

  private int $ruleId;

  private int $tagId;

  /**
   * @var int[]
   */
  private array $createdContactIds = [];

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->install(['org.civicrm.search_kit', 'org.civicrm.afform'])
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    \Civi::$statics[CRM_Civirules_BAO_CiviRulesRule::class]['findRulesByObjectNameAndOp'] = [];
    $this->formName = 'civirulesPublicForm' . random_int(0, 100000);

    Afform::create(FALSE)
      ->setLayoutFormat('html')
      ->setValues([
        'name' => $this->formName,
        'title' => 'CiviRules public form',
        'type' => 'form',
        'permission' => [\CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION],
        'create_submission' => TRUE,
        'layout' => '<af-form ctrl="afform">
          <af-entity type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: false}" security="FBAC" />
          <fieldset af-fieldset="Individual1">
            <af-field name="first_name" />
            <af-field name="last_name" />
          </fieldset>
        </af-form>',
      ])
      ->execute();

    $this->tagId = Tag::create(FALSE)
      ->addValue('name', 'PHPUnit Afform Tag ' . uniqid('', TRUE))
      ->addValue('used_for', ['civicrm_contact'])
      ->execute()->first()['id'];

    $this->ruleId = CiviRulesRule::create(FALSE)
      ->setValues([
        'label' => 'PHPUnit Afform Submission Rule',
        'name' => 'phpunit_afform_submission_rule_' . uniqid('', TRUE),
        'trigger_id' => CiviRulesTrigger::get(FALSE)
          ->addWhere('name', '=', 'afformsubmission_contact')
          ->execute()->single()['id'],
        'trigger_params' => serialize([
          'rule_afform_select' => $this->formName,
          'trigger_op' => 'create,edit',
        ]),
        'is_active' => TRUE,
      ])
      ->execute()->first()['id'];

    CiviRulesRuleAction::create(FALSE)
      ->setValues([
        'rule_id' => $this->ruleId,
        'action_id' => CiviRulesAction::get(FALSE)
          ->addWhere('name', '=', 'contact_tag_add')
          ->execute()->single()['id'],
        'action_params' => ['tag_id' => [$this->tagId]],
        'is_active' => TRUE,
      ])
      ->execute();
  }

  public function tearDown(): void {
    Afform::revert(FALSE)
      ->addWhere('name', '=', $this->formName)
      ->execute();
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

  /**
   * Submits the public form anonymously and returns the ID of the contact it created.
   */
  private function submitForm(array $values): int {
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues($values)
      ->execute()->first();
    $contactId = $result['Individual1'][0]['id'];
    $this->createdContactIds[] = $contactId;
    return $contactId;
  }

  private function hasTagApplied(int $contactId): bool {
    return (bool) EntityTag::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_contact')
      ->addWhere('entity_id', '=', $contactId)
      ->addWhere('tag_id', '=', $this->tagId)
      ->execute()
      ->count();
  }

  public function testRuleActsOnContactCreatedByForm(): void {
    $submitterId = $this->submitForm([
      'Individual1' => [['fields' => ['first_name' => 'Anon', 'last_name' => 'Submitter']]],
    ]);

    $this->assertTrue($this->hasTagApplied($submitterId));
  }

  public static function forgedSubmissions(): array {
    return [
      'entity not on the form' => [
        fn (int $otherId) => [
          'Individual1' => [['fields' => ['first_name' => 'Anon', 'last_name' => 'Submitter']]],
          'Organization1' => [['id' => $otherId]],
        ],
      ],
      'id on an entity of the form' => [
        fn (int $otherId) => [
          'Individual1' => [['fields' => ['first_name' => 'Anon', 'last_name' => 'Submitter'], 'id' => $otherId]],
        ],
      ],
    ];
  }

  /**
   * The submitted values are stored as sent, so entity IDs in them are not trusted.
   *
   * @dataProvider forgedSubmissions
   */
  public function testRuleIgnoresEntityIdsSentBySubmitter(callable $values): void {
    $otherId = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Unrelated')
      ->addValue('last_name', 'PHPUnit')
      ->execute()->first()['id'];
    $this->createdContactIds[] = $otherId;

    $submitterId = $this->submitForm($values($otherId));

    $this->assertFalse($this->hasTagApplied($otherId));
    $this->assertTrue($this->hasTagApplied($submitterId));
  }

}
