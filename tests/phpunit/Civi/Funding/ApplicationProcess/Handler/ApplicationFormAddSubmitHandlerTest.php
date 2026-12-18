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
use Civi\Funding\ApplicationProcess\Command\ApplicationFormAddValidateCommand;
use Civi\Funding\EntityFactory\ApplicationProcessBundleFactory;
use Civi\Funding\EntityFactory\FundingCaseBundleFactory;
use Civi\Funding\Mock\ApplicationProcess\Form\Validation\ApplicationFormValidationResultFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Civi\Funding\ApplicationProcess\Handler\ApplicationFormAddSubmitHandler
 * @covers \Civi\Funding\ApplicationProcess\Command\ApplicationFormAddSubmitCommand
 * @covers \Civi\Funding\ApplicationProcess\Command\ApplicationFormAddSubmitResult
 * @covers \Civi\Funding\ApplicationProcess\Command\AbstractApplicationFormSubmitResult
 */
final class ApplicationFormAddSubmitHandlerTest extends TestCase {

  private ApplicationProcessManager&MockObject $applicationProcessManagerMock;

  private ApplicationFormAddSubmitHandler $handler;

  private ApplicationFormAddValidateHandlerInterface&MockObject $validateHandlerMock;

  protected function setUp(): void {
    parent::setUp();
    $this->applicationProcessManagerMock = $this->createMock(ApplicationProcessManager::class);
    $this->validateHandlerMock = $this->createMock(ApplicationFormAddValidateHandlerInterface::class);
    $this->handler = new ApplicationFormAddSubmitHandler(
      $this->applicationProcessManagerMock,
      $this->validateHandlerMock
    );
  }

  public function testHandle(): void {
    $command = $this->createCommand();

    $validationResult = ApplicationFormValidationResultFactory::createValid();
    $this->validateHandlerMock->method('handle')->with(new ApplicationFormAddValidateCommand(
      $command->getFundingCaseBundle(), $command->getData()
    ))->willReturn($validationResult);

    $applicationProcessBundle = ApplicationProcessBundleFactory::create();
    $this->applicationProcessManagerMock->expects(static::once())->method('create')
      ->with(
        $command->getFundingCaseBundle(),
        $validationResult->getValidatedData()
      )->willReturn($applicationProcessBundle);

    $result = $this->handler->handle($command);

    static::assertTrue($result->isSuccess());
    static::assertSame($validationResult, $result->getValidationResult());
    static::assertSame($applicationProcessBundle, $result->getApplicationProcessBundle());
  }

  public function testHandleInvalid(): void {
    $command = $this->createCommand();

    $errorMessages = ['/field' => ['error']];
    $validationResult = ApplicationFormValidationResultFactory::createInvalid($errorMessages);
    $this->validateHandlerMock->method('handle')->with(new ApplicationFormAddValidateCommand(
      $command->getFundingCaseBundle(), $command->getData()
    ))->willReturn($validationResult);

    $this->applicationProcessManagerMock->expects(static::never())->method('update');

    $result = $this->handler->handle($command);

    static::assertFalse($result->isSuccess());
    static::assertSame($validationResult, $result->getValidationResult());
    static::assertNull($result->getApplicationProcessBundle());
  }

  private function createCommand(): ApplicationFormAddSubmitCommand {
    return new ApplicationFormAddSubmitCommand(
      FundingCaseBundleFactory::create(), ['test' => 'foo'],
    );
  }

}
