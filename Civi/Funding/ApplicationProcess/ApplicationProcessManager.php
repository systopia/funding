<?php
/*
 * Copyright (C) 2022 SYSTOPIA GmbH
 *
 *  This program is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU Affero General Public License as published by
 *  the Free Software Foundation in version 3.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU Affero General Public License for more details.
 *
 *  You should have received a copy of the GNU Affero General Public License
 *  along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types = 1);

namespace Civi\Funding\ApplicationProcess;

use Civi\Api4\FundingApplicationProcess;
use Civi\Api4\Generic\DAODeleteAction;
use Civi\Core\CiviEventDispatcherInterface;
use Civi\Funding\ActivityTypeNames;
use Civi\Funding\Entity\ApplicationProcessEntity;
use Civi\Funding\Entity\ApplicationProcessEntityBundle;
use Civi\Funding\Entity\FullApplicationProcessStatus;
use Civi\Funding\Entity\FundingCaseBundle;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessCreatedEvent;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessDeletedEvent;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessPreCreateEvent;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessPreDeleteEvent;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessPreUpdateEvent;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessUpdatedEvent;
use Civi\Funding\Form\Application\ValidatedApplicationDataInterface;
use Civi\Funding\FundingCase\FundingCaseManager;
use Civi\RemoteTools\Api4\Api4Interface;
use Civi\RemoteTools\Api4\Query\Comparison;
use Civi\RemoteTools\Api4\Query\ConditionInterface;
use Webmozart\Assert\Assert;

class ApplicationProcessManager {

  public function __construct(
    private readonly ApplicationProcessActivityManager $activityManager,
    private readonly Api4Interface $api4,
    private readonly ApplicationProcessCreator $applicationProcessCreator,
    private readonly CiviEventDispatcherInterface $eventDispatcher,
    private readonly FundingCaseManager $fundingCaseManager
  ) {}

  /**
   * @throws \CRM_Core_Exception
   */
  public function countBy(ConditionInterface $where): int {
    return $this->api4->countEntities(
      FundingApplicationProcess::getEntityName(),
      $where,
      ['checkPermissions' => FALSE],
    );
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function countByFundingCaseId(int $fundingCaseId): int {
    $action = FundingApplicationProcess::get(FALSE)
      ->addWhere('funding_case_id', '=', $fundingCaseId)
      ->selectRowCount();

    return $this->api4->executeAction($action)->countMatched();
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function create(
    FundingCaseBundle $fundingCaseBundle,
    ValidatedApplicationDataInterface $data
  ): ApplicationProcessEntityBundle {
    $applicationProcessBundle = $this->applicationProcessCreator->create($fundingCaseBundle, $data);
    $event = new ApplicationProcessPreCreateEvent($applicationProcessBundle);
    $this->eventDispatcher->dispatch(ApplicationProcessPreCreateEvent::class, $event);

    $applicationProcess = $applicationProcessBundle->getApplicationProcess();
    $action = FundingApplicationProcess::create(FALSE)
      ->setValues($applicationProcess->toArray());

    $persistedValues = $this->api4->executeAction($action)->single();
    unset($persistedValues['custom']);
    unset($persistedValues['check_permissions']);
    // Append $applicationProcess->toArray() to keep custom values.
    $applicationProcess->setValues($persistedValues + $applicationProcess->toArray());
    $applicationProcess->reformatDates();

    $event = new ApplicationProcessCreatedEvent($applicationProcessBundle);
    $this->eventDispatcher->dispatch(ApplicationProcessCreatedEvent::class, $event);

    return $applicationProcessBundle;
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function get(int $id): ?ApplicationProcessEntity {
    $action = FundingApplicationProcess::get(FALSE)
      ->addWhere('id', '=', $id);

    return ApplicationProcessEntity::singleOrNullFromApiResult($this->api4->executeAction($action));
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function getBundle(int $applicationProcessId): ?ApplicationProcessEntityBundle {
    $applicationProcess = $this->get($applicationProcessId);

    return NULL === $applicationProcess ? NULL : $this->getBundleForObject($applicationProcess);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function getBundleForObject(
    ApplicationProcessEntity $applicationProcess
  ): ApplicationProcessEntityBundle {
    $fundingCaseBundle = $this->fundingCaseManager->getBundle($applicationProcess->getFundingCaseId());
    Assert::notNull($fundingCaseBundle);

    return new ApplicationProcessEntityBundle(
      $applicationProcess,
      $fundingCaseBundle->getFundingCase(),
      $fundingCaseBundle->getFundingCaseType(),
      $fundingCaseBundle->getFundingProgram()
    );
  }

  /**
   * @phpstan-return array<string, mixed>
   *
   * @throws \CRM_Core_Exception
   */
  public function getCustomFields(ApplicationProcessEntity $applicationProcess): array {
    $customFields = $this->api4->execute(FundingApplicationProcess::getEntityName(), 'get', [
      'select' => ['custom.*'],
      'where' => [['id', '=', $applicationProcess->getId()]],
    ])->single();
    unset($customFields['id']);

    return $customFields;
  }

  /**
   * @phpstan-return list<ApplicationProcessEntity>
   *
   * @throws \CRM_Core_Exception
   */
  public function getAll(): array {
    // @phpstan-ignore-next-line
    return ApplicationProcessEntity::allFromApiResult(
      $this->api4->getEntities(FundingApplicationProcess::getEntityName())
    );
  }

  /**
   * @return list<ApplicationProcessEntityBundle>
   *
   * @throws \CRM_Core_Exception
   */
  public function getAllBundles(): array {
    return array_map(
      [$this, 'getBundleForObject'],
      $this->getAll(),
    );
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function getAmountEligibleByFundingCaseId(int $fundingCaseId): float {
    return round($this->api4->executeAction(FundingApplicationProcess::get(FALSE)
      ->addSelect('SUM(amount_eligible) AS sum_amount_eligible')
      ->addWhere('funding_case_id', '=', $fundingCaseId)
    )->first()['sum_amount_eligible'] ?? 0.0, 2);
  }

  /**
   * @phpstan-param array<string, 'ASC'|'DESC'> $orderBy
   *
   * @phpstan-return array<ApplicationProcessEntity>
   *
   * @throws \CRM_Core_Exception
   */
  public function getBy(
    ConditionInterface $condition,
    array $orderBy = [],
    int $limit = 0,
    int $offset = 0,
    ?string $indexBy = NULL
  ): array {
    $result = $this->api4->getEntities(
      FundingApplicationProcess::getEntityName(),
      $condition,
      $orderBy,
      $limit,
      $offset
    );

    if (NULL !== $indexBy) {
      $result->indexBy($indexBy);
    }

    return ApplicationProcessEntity::allFromApiResult($result);
  }

  /**
   * @param array<string, 'ASC'|'DESC'> $orderBy
   *
   * @return array<ApplicationProcessEntityBundle>
   *
   * @throws \CRM_Core_Exception
   */
  public function getBundlesBy(
    ConditionInterface $condition,
    array $orderBy = [],
    int $limit = 0,
    int $offset = 0,
    ?string $indexBy = NULL
  ): array {
    return array_map(
      [$this, 'getBundleForObject'],
      $this->getBy($condition, $orderBy, $limit, $offset, $indexBy),
    );
  }

  /**
   * @throws \CRM_Core_Exception
   *
   * @phpstan-return array<int, FullApplicationProcessStatus>
   *   Status of other application processes in same funding case indexed by ID.
   */
  public function getStatusListByFundingCaseId(int $fundingCaseId): array {
    $action = $this->api4->createGetAction(FundingApplicationProcess::getEntityName())
      ->setCheckPermissions(FALSE)
      ->addSelect('id', 'status', 'is_review_calculative', 'is_review_content')
      ->addWhere('funding_case_id', '=', $fundingCaseId);

    $statusList = [];
    $result = $this->api4->executeAction($action);
    /** @phpstan-var array{id: int, status: string, is_review_calculative: bool|null, is_review_content: bool|null} $values */
    foreach ($result as $values) {
      $statusList[$values['id']] = new FullApplicationProcessStatus(
        $values['status'], $values['is_review_calculative'], $values['is_review_content']
      );
    }

    return $statusList;
  }

  /**
   * @return array<int, \Civi\Funding\Entity\FullApplicationProcessStatus>
   *   Status of other application processes in same funding case indexed by ID.
   *
   * @throws \CRM_Core_Exception
   */
  public function getStatusList(ApplicationProcessEntityBundle $applicationProcessBundle): array {
    $statusList = $this->getStatusListByFundingCaseId(
      $applicationProcessBundle->getFundingCase()->getId()
    );
    unset($statusList[$applicationProcessBundle->getApplicationProcess()->getId()]);

    return $statusList;
  }

  /**
   * @phpstan-return array<int, ApplicationProcessEntity>
   *   Indexed by id.
   *
   * @throws \CRM_Core_Exception
   */
  public function getByFundingCaseId(int $fundingCaseId): array {
    return $this->getBy(Comparison::new('funding_case_id', '=', $fundingCaseId), [], 0, 0, 'id');
  }

  /**
   * @return array<int, ApplicationProcessEntityBundle>
   *   Indexed by id.
   */
  public function getBundlesByFundingCaseId(int $fundingCaseId): array {
    return array_map(
      [$this, 'getBundleForObject'],
      $this->getByFundingCaseId($fundingCaseId),
    );
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function getFirstByFundingCaseId(int $fundingCaseId): ?ApplicationProcessEntity {
    return $this->getBy(Comparison::new('funding_case_id', '=', $fundingCaseId), ['id' => 'ASC'], 1)[0] ?? NULL;
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function getFirstBundleByFundingCaseId(int $fundingCaseId): ?ApplicationProcessEntityBundle {
    $applicationProcess = $this->getFirstByFundingCaseId($fundingCaseId);

    return NULL === $applicationProcess ? NULL : $this->getBundleForObject($applicationProcess);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function update(ApplicationProcessEntityBundle $applicationProcessBundle): void {
    $applicationProcess = $applicationProcessBundle->getApplicationProcess();
    if ('@previous' === $applicationProcess->getStatus()) {
      $applicationProcess->setStatus($this->getPreviousStatus($applicationProcess));
    }

    $applicationProcess->setModificationDate(new \DateTime(date('YmdHis')));

    $previousApplicationProcessBundle = $this->getBundle($applicationProcess->getId());
    Assert::notNull($previousApplicationProcessBundle, 'Application process could not be loaded');

    $event = new ApplicationProcessPreUpdateEvent(
      $previousApplicationProcessBundle,
      $applicationProcessBundle,
    );
    $this->eventDispatcher->dispatch(ApplicationProcessPreUpdateEvent::class, $event);

    $action = FundingApplicationProcess::update(FALSE)
      ->setValues($applicationProcess->toArray());
    $this->api4->executeAction($action);

    $event = new ApplicationProcessUpdatedEvent(
      $previousApplicationProcessBundle,
      $applicationProcessBundle,
    );
    $this->eventDispatcher->dispatch(ApplicationProcessUpdatedEvent::class, $event);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function delete(ApplicationProcessEntityBundle $applicationProcessBundle): void {
    $preDeleteEvent = new ApplicationProcessPreDeleteEvent($applicationProcessBundle);
    $this->eventDispatcher->dispatch(ApplicationProcessPreDeleteEvent::class, $preDeleteEvent);

    $action = (new DAODeleteAction(FundingApplicationProcess::getEntityName(), 'delete'))
      ->setCheckPermissions(FALSE)
      ->addWhere('id', '=', $applicationProcessBundle->getApplicationProcess()->getId());
    $this->api4->executeAction($action);

    $deletedEvent = new ApplicationProcessDeletedEvent($applicationProcessBundle);
    $this->eventDispatcher->dispatch(ApplicationProcessDeletedEvent::class, $deletedEvent);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  private function getPreviousStatus(ApplicationProcessEntity $applicationProcess): string {
    $activity = $this->activityManager->getLastByApplicationProcessAndType(
      $applicationProcess->getId(),
      ActivityTypeNames::FUNDING_APPLICATION_STATUS_CHANGE
    );
    if (NULL === $activity) {
      throw new \RuntimeException(sprintf(
        'No status change activity found for application process with ID %d',
        $applicationProcess->getId()
      ));
    }

    $previousStatus = $activity->get('funding_application_status_change.from_status');
    Assert::stringNotEmpty($previousStatus);

    return $previousStatus;
  }

}
