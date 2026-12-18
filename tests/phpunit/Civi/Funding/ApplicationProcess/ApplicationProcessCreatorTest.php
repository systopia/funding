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

use Civi\Funding\ApplicationProcess\StatusDeterminer\ApplicationProcessStatusDeterminerInterface;
use Civi\Funding\EntityFactory\FundingCaseBundleFactory;
use Civi\Funding\EntityFactory\FundingCaseTypeFactory;
use Civi\Funding\FundingCaseType\MetaData\ApplicationProcessAction;
use Civi\Funding\FundingCaseTypeServiceLocator;
use Civi\Funding\FundingCaseTypeServiceLocatorContainer;
use Civi\Funding\Mock\Form\ValidatedApplicationDataMock;
use Civi\Funding\Mock\FundingCaseType\MetaData\FundingCaseTypeMetaDataMock;
use Civi\Funding\Mock\FundingCaseType\MetaData\FundingCaseTypeMetaDataProviderMock;
use Civi\Funding\Mock\Psr\PsrContainer;
use Civi\Funding\Mock\RequestContext\TestRequestContext;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\PhpUnit\ClockMock;

/**
 * @covers \Civi\Funding\ApplicationProcess\ApplicationProcessCreator
 */
final class ApplicationProcessCreatorTest extends TestCase {

  private ApplicationProcessCreator $creator;

  private FundingCaseTypeMetaDataMock $metaData;

  private MockObject&ApplicationProcessStatusDeterminerInterface $statusDeterminerMock;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();
    ClockMock::register(__CLASS__);
    ClockMock::withClockMock(123456);
  }

  public static function tearDownAfterClass(): void {
    parent::tearDownAfterClass();
    ClockMock::withClockMock(FALSE);
  }

  protected function setUp(): void {
    parent::setUp();
    $this->metaData = new FundingCaseTypeMetaDataMock();
    $this->statusDeterminerMock = $this->createMock(ApplicationProcessStatusDeterminerInterface::class);
    $serviceLocatorContainer = new FundingCaseTypeServiceLocatorContainer(new PsrContainer([
      FundingCaseTypeFactory::DEFAULT_NAME => new FundingCaseTypeServiceLocator(new PsrContainer([
        ApplicationProcessStatusDeterminerInterface::class => $this->statusDeterminerMock,
      ])),
    ]));

    $this->creator = new ApplicationProcessCreator(
      new FundingCaseTypeMetaDataProviderMock($this->metaData),
      TestRequestContext::newRemote(12),
      $serviceLocatorContainer
    );
  }

  public function test(): void {
    $fundingCaseBundle = FundingCaseBundleFactory::create();
    $data = new ValidatedApplicationDataMock(data: ['_action' => 'test'], mappedData: ['my.field' => 'test']);

    $this->metaData->addApplicationProcessAction(new ApplicationProcessAction(['name' => 'test', 'label' => 'Test']));
    $this->statusDeterminerMock->method('getInitialStatus')
      ->with('test')
      ->willReturn('test_status');

    $applicationProcessBundle = $this->creator->create($fundingCaseBundle, $data);
    static::assertSame($fundingCaseBundle->getFundingCase(), $applicationProcessBundle->getFundingCase());
    static::assertSame($fundingCaseBundle->getFundingCaseType(), $applicationProcessBundle->getFundingCaseType());
    static::assertSame($fundingCaseBundle->getFundingProgram(), $applicationProcessBundle->getFundingProgram());

    $applicationProcessValues = $applicationProcessBundle->getApplicationProcess()->toArray();
    static::assertNotEmpty($applicationProcessValues['identifier']);
    unset($applicationProcessValues['identifier']);
    static::assertEquals([
      'funding_case_id' => $fundingCaseBundle->getFundingCase()->getId(),
      'status' => 'test_status',
      'title' => ValidatedApplicationDataMock::TITLE,
      'short_description' => ValidatedApplicationDataMock::SHORT_DESCRIPTION,
      'request_data' => ValidatedApplicationDataMock::APPLICATION_DATA,
      'amount_requested' => ValidatedApplicationDataMock::AMOUNT_REQUESTED,
      'amount_eligible' => 0.0,
      'creation_date' => date('Y-m-d H:i:s'),
      'modification_date' => date('Y-m-d H:i:s'),
      'start_date' => ValidatedApplicationDataMock::START_DATE,
      'end_date' => ValidatedApplicationDataMock::END_DATE,
      'first_application_date' => NULL,
      'first_application_contact_id' => NULL,
      'last_application_date' => NULL,
      'last_application_contact_id' => NULL,
      'is_review_content' => NULL,
      'reviewer_cont_contact_id' => NULL,
      'is_review_calculative' => NULL,
      'reviewer_calc_contact_id' => NULL,
      'first_statement_of_eligibility_date' => NULL,
      'first_statement_of_eligibility_contact_id' => NULL,
      'last_statement_of_eligibility_date' => NULL,
      'last_statement_of_eligibility_contact_id' => NULL,
      'is_eligible' => NULL,
      'is_in_work' => TRUE,
      'is_rejected' => FALSE,
      'is_withdrawn' => FALSE,
      'my.field' => 'test',
    ], $applicationProcessValues);
  }

  public function testApplyAction(): void {
    $fundingCaseBundle = FundingCaseBundleFactory::create();
    $data = new ValidatedApplicationDataMock(data: ['_action' => 'test']);

    $this->metaData->addApplicationProcessAction(
      new ApplicationProcessAction(['name' => 'test', 'label' => 'Test', 'apply' => TRUE])
    );
    $this->statusDeterminerMock->method('getInitialStatus')
      ->with('test')
      ->willReturn('test_status');

    $applicationProcessBundle = $this->creator->create($fundingCaseBundle, $data);
    static::assertSame($fundingCaseBundle->getFundingCase(), $applicationProcessBundle->getFundingCase());
    static::assertSame($fundingCaseBundle->getFundingCaseType(), $applicationProcessBundle->getFundingCaseType());
    static::assertSame($fundingCaseBundle->getFundingProgram(), $applicationProcessBundle->getFundingProgram());

    $applicationProcessValues = $applicationProcessBundle->getApplicationProcess()->toArray();
    static::assertNotEmpty($applicationProcessValues['identifier']);
    unset($applicationProcessValues['identifier']);
    static::assertEquals([
      'funding_case_id' => $fundingCaseBundle->getFundingCase()->getId(),
      'status' => 'test_status',
      'title' => ValidatedApplicationDataMock::TITLE,
      'short_description' => ValidatedApplicationDataMock::SHORT_DESCRIPTION,
      'request_data' => ValidatedApplicationDataMock::APPLICATION_DATA,
      'amount_requested' => ValidatedApplicationDataMock::AMOUNT_REQUESTED,
      'amount_eligible' => 0.0,
      'creation_date' => date('Y-m-d H:i:s'),
      'modification_date' => date('Y-m-d H:i:s'),
      'start_date' => ValidatedApplicationDataMock::START_DATE,
      'end_date' => ValidatedApplicationDataMock::END_DATE,
      'first_application_date' => date('Y-m-d H:i:s'),
      'first_application_contact_id' => 12,
      'last_application_date' => date('Y-m-d H:i:s'),
      'last_application_contact_id' => 12,
      'is_review_content' => NULL,
      'reviewer_cont_contact_id' => NULL,
      'is_review_calculative' => NULL,
      'reviewer_calc_contact_id' => NULL,
      'first_statement_of_eligibility_date' => NULL,
      'first_statement_of_eligibility_contact_id' => NULL,
      'last_statement_of_eligibility_date' => NULL,
      'last_statement_of_eligibility_contact_id' => NULL,
      'is_eligible' => NULL,
      'is_in_work' => TRUE,
      'is_rejected' => FALSE,
      'is_withdrawn' => FALSE,
    ], $applicationProcessValues);
  }

}
