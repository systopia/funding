<?php
/*
 * Copyright (C) 2026 SYSTOPIA GmbH
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option) any
 * later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types = 1);

namespace Civi\Funding\ApplicationProcess;

use Civi\Funding\Entity\ApplicationProcessEntity;
use Civi\Funding\Entity\ApplicationProcessEntityBundle;
use Civi\Funding\Entity\FundingCaseBundle;
use Civi\Funding\Form\Application\ValidatedApplicationDataInterface;
use Civi\Funding\FundingCaseType\FundingCaseTypeMetaDataProviderInterface;
use Civi\Funding\FundingCaseTypeServiceLocatorContainer;
use Civi\Funding\Util\DateTimeUtil;
use Civi\Funding\Util\Uuid;
use Civi\RemoteTools\RequestContext\RequestContextInterface;

/**
 * @internal Meant to be used only in {@link ApplicationProcessManager}.
 */
class ApplicationProcessCreator {

  public function __construct(
    private readonly FundingCaseTypeMetaDataProviderInterface $metaDataProvider,
    private readonly RequestContextInterface $requestContext,
    private readonly FundingCaseTypeServiceLocatorContainer $serviceLocatorContainer,
  ) {}

  /**
   * @throws \CRM_Core_Exception
   */
  public function create(
    FundingCaseBundle $fundingCaseBundle,
    ValidatedApplicationDataInterface $data
  ): ApplicationProcessEntityBundle {
    /** @var string $now */
    // @phpstan-ignore varTag.type
    $now = date('Y-m-d H:i:s');

    $action = $this->metaDataProvider->get($fundingCaseBundle->getFundingCaseType()->getName())
      ->getApplicationProcessAction($data->getAction());

    if (TRUE === $action?->isApply()) {
      $applicationDate = $now;
      $applicationContactId = $this->requestContext->getContactId();
    }
    else {
      $applicationDate = NULL;
      $applicationContactId = NULL;
    }

    $statusDeterminer = $this->serviceLocatorContainer->get($fundingCaseBundle->getFundingCaseType()->getName())
      ->getApplicationProcessStatusDeterminer();

    $applicationProcess = ApplicationProcessEntity::fromArray([
      // Initialize with random UUID
      'identifier' => Uuid::generateRandom(),
      'funding_case_id' => $fundingCaseBundle->getFundingCase()->getId(),
      'status' => $statusDeterminer->getInitialStatus($data->getAction()),
      'title' => $data->getTitle(),
      'short_description' => $data->getShortDescription(),
      'request_data' => $data->getApplicationData(),
      'amount_requested' => $data->getAmountRequested(),
      'amount_eligible' => 0.0,
      'creation_date' => $now,
      'modification_date' => $now,
      'start_date' => DateTimeUtil::toDateTimeStrOrNull($data->getStartDate()),
      'end_date' => DateTimeUtil::toDateTimeStrOrNull($data->getEndDate()),
      'first_application_date' => $applicationDate,
      'first_application_contact_id' => $applicationContactId,
      'last_application_date' => $applicationDate,
      'last_application_contact_id' => $applicationContactId,
      'is_review_content' => NULL,
      'reviewer_cont_contact_id' => NULL,
      'is_review_calculative' => NULL,
      'reviewer_calc_contact_id' => NULL,
      'first_statement_of_eligibility_date' => NULL,
      'first_statement_of_eligibility_contact_id' => NULL,
      'last_statement_of_eligibility_date' => NULL,
      'last_statement_of_eligibility_contact_id' => NULL,
      // Status flags will be updated by subscriber before persist.
      'is_eligible' => NULL,
      'is_in_work' => TRUE,
      'is_rejected' => FALSE,
      'is_withdrawn' => FALSE,
    ]);

    // @phpstan-ignore argument.type
    $applicationProcess->setValues($applicationProcess->toArray() + $data->getMappedData());

    return new ApplicationProcessEntityBundle(
      $applicationProcess,
      $fundingCaseBundle->getFundingCase(),
      $fundingCaseBundle->getFundingCaseType(),
      $fundingCaseBundle->getFundingProgram()
    );
  }

}
