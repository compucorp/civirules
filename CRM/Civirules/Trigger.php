<?php

use Civi\Api4\CiviRulesRuleCondition;

abstract class CRM_Civirules_Trigger {

  /**
   * The Rule ID
   *
   * @var int
   */
  protected int $ruleId;

  /**
   * The Rule Trigger ID
   *
   * @var int
   */
  protected int $triggerId;

  protected string $triggerName;

  /**
   * The Trigger Params
   *
   * @var array
   */
  protected array $triggerParams = [];

  /**
   * @var \CRM_Civirules_TriggerData_TriggerData
   */
  protected \CRM_Civirules_TriggerData_TriggerData $triggerData;

  /**
   * @var string
   */
  protected string $ruleTitle;

  /**
   * @var bool
   */
  protected bool $ruleDebugEnabled;

  /**
   * @var string
   */
  protected string $ruleCreatedDate;

  /**
   * The Rule Conditions
   * Conditions are cached in this variable
   *
   * @var array
   */
  protected array $ruleConditions;

  /**
   * Cache for getProvidedEntities(), scoped to this instance.
   *
   * @var array|null
   */
  protected ?array $providedEntities = NULL;

  /**
   * If this trigger is associated with an entity this will return the entity name (eg. Contact)
   *
   * @return string|null
   */
  public function getEntityName(): ?string {
    return NULL;
  }

  public function __construct($trigger = NULL) {
    if (isset($trigger)) {
      $this->triggerId = $trigger['id'] ?? NULL;
      $this->triggerName = $trigger['name'] ?? NULL;
    }
  }

  /**
   * Restores a trigger from a delayed action queue item.
   *
   * Items queued before the properties were typed can hold values the types
   * reject, such as a NULL ruleTitle or a FALSE triggerParams.
   */
  public function __unserialize(array $data): void {
    foreach ($data as $key => $value) {
      $class = static::class;
      $name = $key;
      if (str_starts_with($key, "\0")) {
        [, $declaringClass, $name] = explode("\0", $key, 3);
        if ($declaringClass !== '*') {
          $class = $declaringClass;
        }
      }
      if (!property_exists($class, $name)) {
        continue;
      }
      $property = new ReflectionProperty($class, $name);
      if (!$property->isStatic()) {
        $this->restoreProperty($property, $value);
      }
    }
  }

  /**
   * Sets a restored property, converting a value its type rejects. A value
   * that cannot be converted leaves the property unset, so its getter loads
   * it from the rule.
   */
  private function restoreProperty(ReflectionProperty $property, $value): void {
    if (PHP_VERSION_ID < 80100) {
      $property->setAccessible(TRUE);
    }
    try {
      $property->setValue($this, $value);
      return;
    }
    catch (TypeError $e) {
    }
    $type = $property->getType();
    if (!$type instanceof ReflectionNamedType) {
      return;
    }
    if ($type->getName() === 'array') {
      $property->setValue($this, []);
    }
    elseif ($type->getName() === 'int' && is_numeric($value)) {
      $property->setValue($this, (int) $value);
    }
    elseif ($type->getName() === 'bool' && is_scalar($value)) {
      $property->setValue($this, (bool) $value);
    }
  }

  /**
   * @param int $ruleId
   *
   * @return void
   */
  public function setRuleId(int $ruleId) {
    $this->ruleId = $ruleId;
  }

  /**
   * This is stored as a serialized array in the database
   *
   * @param string $triggerParams
   *
   * @return void
   */
  public function setTriggerParams(string $triggerParams) {
    try {
      // Deprecated compatibility check - remove once all data migrated to array storage
      $triggerParams = CRM_Core_DAO::unSerializeField($triggerParams, CRM_Core_DAO::SERIALIZE_PHP);
      // If unserialize fails, FALSE is returned. We need an array
      $this->triggerParams = $triggerParams ?: [];
    }
    catch (TypeError $e) {
      \Civi::log()->error('CiviRules setTriggerParams: Could not unserialize trigger params.');
      // Something went wrong, set to empty array
      $this->triggerParams = [];
    }
  }

  /**
   * @return array
   */
  public function getTriggerParams(): array {
    return $this->triggerParams;
  }

  /**
   * @return int
   */
  public function getRuleId(): int {
    return $this->ruleId;
  }

  /**
   * @param int $triggerId
   *
   * @return void
   */
  public function setTriggerId(int $triggerId) {
    $this->triggerId = $triggerId;
  }

  /**
   * @return int
   */
  public function getTriggerId(): int {
    return $this->triggerId;
  }

  /**
   * @param \CRM_Civirules_TriggerData_TriggerData $triggerData
   *
   * @return void
   */
  public function setTriggerData(\CRM_Civirules_TriggerData_TriggerData $triggerData) {
    $this->triggerData = $triggerData;
  }

  /**
   * @return \CRM_Civirules_TriggerData_TriggerData
   */
  public function getTriggerData(): \CRM_Civirules_TriggerData_TriggerData {
    return $this->triggerData;
  }

  /**
   * Check if the triggerData has been set
   *
   * @return bool
   */
  public function hasTriggerData(): bool {
    return isset($this->triggerData);
  }

  /**
   * @return string
   */
  public function getRuleTitle(): string {
    if (!isset($this->ruleTitle) && !empty($this->ruleId)) {
      $rule = new CRM_Civirules_BAO_CiviRulesRule();
      $rule->id = $this->ruleId;
      if ($rule->find(TRUE)) {
        $this->ruleTitle = $rule->label;
      }
    }
    return $this->ruleTitle ?? '';
  }

  /**
   * @return bool
   */
  public function getRuleDebugEnabled(): bool {
    if (!isset($this->ruleDebugEnabled) && !empty($this->ruleId)) {
      $rule = new CRM_Civirules_BAO_CiviRulesRule();
      $rule->id = $this->ruleId;
      if ($rule->find(TRUE)) {
        $this->ruleDebugEnabled = $rule->is_debug;
      }
    }
    return $this->ruleDebugEnabled ?? FALSE;
  }

  /**
   * @return string
   */
  public function getRuleCreatedDate(): string {
    if (!isset($this->ruleCreatedDate) && !empty($this->ruleId)) {
      $rule = new CRM_Civirules_BAO_CiviRulesRule();
      $rule->id = $this->ruleId;
      if ($rule->find(TRUE)) {
        $this->ruleCreatedDate = $rule->created_date;
      }
    }
    return $this->ruleCreatedDate ?? '';
  }

  /**
   * Does this trigger act on a backlog of existing entities, and therefore
   * offer a configurable date before which it will not act?
   *
   * @return bool
   */
  public function supportsTriggerFromDate(): bool {
    return FALSE;
  }

  /**
   * Retrieve rule conditions for the current rule.
   * Results are cached.
   *
   * @return array
   */
  public function getRuleConditions(): array {
    if (!isset($this->ruleConditions) && !empty($this->ruleId)) {
      $this->ruleConditions = CiviRulesRuleCondition::get(FALSE)
        ->addWhere('rule_id', '=', $this->ruleId)
        ->addWhere('is_active', '=', TRUE)
        ->addOrderBy('weight', 'ASC')
        ->addOrderBy('id', 'ASC')
        ->execute()
        ->getArrayCopy();
    }
    return $this->ruleConditions ?? [];
  }

  /**
   * Returns an array of entities on which the trigger reacts
   *
   * @return CRM_Civirules_TriggerData_EntityDefinition
   */
  abstract protected function reactOnEntity();

  /**
   * Returns the name of the trigger data class.
   *
   * This function could be overridden in a child class.
   *
   * @return String
   */
  public function getTriggerDataClassName() {
    return 'CRM_Civirules_TriggerData_TriggerData';
  }

  /**
   * @return array of CRM_Civirules_TriggerData_EntityDefinition
   */
  public function getProvidedEntities(): array {
    if ($this->providedEntities === NULL) {
      $additionalEntities = $this->getAdditionalEntities();
      foreach ($additionalEntities as $entity) {
        $entities[$entity->key] = $entity;
      }

      $entity = $this->reactOnEntity();
      $entities[$entity->key] = $entity;
      $this->providedEntities = $entities;
    }

    return $this->providedEntities;
  }

  /**
   * @return \CRM_Civirules_TriggerData_EntityDefinition
   */
  public function getReactOnEntity() {
    return $this->reactOnEntity();
  }

  /**
   * Checks whether the trigger provides a certain entity.
   *
   * @param string $entity
   *
   * @return bool
   */
  public function doesProvideEntity(string $entity): bool {
    return $this->doesProvideEntities([$entity]);
  }

  /**
   * Checks whether the trigger provides a certain set of entities
   *
   * @param array<string> $entities
   *
   * @return bool
   */
  public function doesProvideEntities(array $entities): bool {
    $availableEntities = $this->getProvidedEntities();
    foreach ($entities as $entity) {
      $entityPresent = FALSE;
      foreach ($availableEntities as $providedEntity) {
        if (strtolower($providedEntity->entity) == strtolower($entity)) {
          $entityPresent = TRUE;
        }
      }
      if (!$entityPresent) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Returns an array of additional entities provided in this trigger
   *
   * @return array of CRM_Civirules_TriggerData_EntityDefinition
   */
  protected function getAdditionalEntities() {
    $reactOnEntity = $this->reactOnEntity();
    $entities = [];
    if (strtolower($reactOnEntity->key) != strtolower('Contact')) {
      $entities[] = new CRM_Civirules_TriggerData_EntityDefinition('Contact', 'Contact', 'CRM_Contact_DAO_Contact', 'Contact');
    }
    return $entities;
  }

  /**
   * Returns a redirect url to extra data input from the user after adding a trigger
   *
   * Return false if you do not need extra data input
   *
   * @param int $ruleId
   *
   * @return bool|string
   */
  public function getExtraDataInputUrl($ruleId) {
    return FALSE;
  }

  /**
   * @param string $url
   * @param int $ruleID
   *
   * @return string
   */
  public function getFormattedExtraDataInputUrl(string $url, int $ruleID): string {
    return CRM_Utils_System::url($url, 'rule_id=' . $ruleID, FALSE, NULL, FALSE, FALSE, TRUE);
  }

  /**
   * Returns a calculated description of this trigger
   * If the trigger has parameters this this function should provide a user-friendly description of those parameters
   * See also: getHelpText()
   * You could return the contents of getHelpText('triggerDescriptionWithParams') if you want a generic description and the trigger has no configurable
   * parameters.
   *
   * @return string
   */
  public function getTriggerDescription(): string {
    // If you implement getHelpText('triggerDescriptionWithParams') then you don't need to implement this function!
    return '';
  }

  /**
   * Alter the trigger data with extra data
   *
   * @param \CRM_Civirules_TriggerData_TriggerData $triggerData
   */
  public function alterTriggerData(CRM_Civirules_TriggerData_TriggerData &$triggerData) {
    $hook_invoker = CRM_Civirules_Utils_HookInvoker::singleton();
    $hook_invoker->hook_civirules_alterTriggerData($triggerData);
  }

  /**
   * Trigger a rule for this trigger
   *
   * @param string $op
   * @param string $objectName
   * @param int $objectId
   * @param object $objectRef
   * @param string $eventID
   */
  public function triggerTrigger($op, $objectName, $objectId, $objectRef, $eventID) {
    if (!$this->hasTriggerData()) {
      throw new CRM_Core_Exception('CiviRules: Trigger data is empty. You need to call setTriggerData() first');
    }

    try {
      CRM_Civirules_Engine::triggerRule($this, $this->getTriggerData());
    }
    catch (Throwable $e) {
      \Civi::log()->error('Failed to trigger rule: ' . $e->getMessage());
    }
  }

  /**
   * Get various types of help text for the trigger:
   *   - triggerDescription: When choosing from a list of triggers, explains what the trigger does.
   *   - triggerDescriptionWithParams: When a trigger has been configured for a rule provides a
   *       user friendly description of the trigger and params (see $this->getTriggerDescription())
   *   - triggerParamsHelp (default): If the trigger has configurable params, show this help text when configuring
   * @param string $context
   *
   * @return string
   */
  public function getHelpText(string $context): string {
    // Child classes should override this function

    switch ($context) {
      case 'triggerDescriptionWithParams':
        return $this->getTriggerDescription();

      case 'triggerDescription':
      case 'triggerParamsHelp':
      default:
        // Historically getHelpText() was on the form class.
        // But we have no way to get the form class - only the path via getExtraDataInputUrl()
        // The Form *does* have access to the trigger class via $this->triggerClass so if getHelpText()
        //   is on the triggerClass we can just do $this->triggerClass->getHelpText().

        // getHelpText() doesn't exist on trigger class.
        // Try to get Form class for trigger and see if getHelpText() exists there
        $classBits = explode('_', get_class($this));

        $formClass = $classBits[0] . '_' . $classBits[1] . '_Form';
        for ($i = 2; $i < count($classBits); $i++) {
          $formClass .= '_' . $classBits[$i];
        }
        if (class_exists($formClass) && method_exists($formClass, 'getHelpText')) {
          $helpText = (new $formClass())->getHelpText();
        }
    }

    return $helpText ?? '';
  }

}
