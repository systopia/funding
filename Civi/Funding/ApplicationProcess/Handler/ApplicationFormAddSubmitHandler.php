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

namespace Civi\Funding\ApplicationProcess\Handler;

use Civi\Funding\ApplicationProcess\ApplicationProcessManager;
use Civi\Funding\ApplicationProcess\Command\ApplicationFormAddSubmitCommand;
use Civi\Funding\ApplicationProcess\Command\ApplicationFormAddSubmitResult;
use Civi\Funding\ApplicationProcess\Command\ApplicationFormAddValidateCommand;
use Civi\Funding\ApplicationProcess\Form\Validation\ApplicationFormValidationResult;

final class ApplicationFormAddSubmitHandler implements ApplicationFormAddSubmitHandlerInterface {

  public function __construct(
    private readonly ApplicationProcessManager $applicationProcessManager,
    private readonly ApplicationFormAddValidateHandlerInterface $validateHandler
  ) {}

  /**
   * @throws \CRM_Core_Exception
   */
  public function handle(ApplicationFormAddSubmitCommand $command): ApplicationFormAddSubmitResult {
    $validationResult = $this->validateHandler->handle(new ApplicationFormAddValidateCommand(
      $command->getFundingCaseBundle(), $command->getData(),
    ));

    if ($validationResult->isValid()) {
      return $this->handleValid($command, $validationResult);
    }
    else {
      return ApplicationFormAddSubmitResult::createError($validationResult);
    }
  }

  /**
   * @throws \CRM_Core_Exception
   */
  private function handleValid(
    ApplicationFormAddSubmitCommand $command,
    ApplicationFormValidationResult $validationResult
  ): ApplicationFormAddSubmitResult {
    $applicationProcessBundle = $this->applicationProcessManager->create(
      $command->getFundingCaseBundle(),
      $validationResult->getValidatedData()
    );

    return ApplicationFormAddSubmitResult::createSuccess(
      $validationResult,
      $applicationProcessBundle,
    );
  }

}
