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

use Civi\Api4\CustomField;
use Civi\Api4\CustomGroup;
use Civi\Api4\FundingApplicationProcess;
use Civi\Api4\Generic\DAOGetAction;
use Civi\Core\CiviEventDispatcherInterface;
use Civi\Funding\AbstractFundingHeadlessTestCase;
use Civi\Funding\ActivityTypeNames;
use Civi\Funding\Entity\ActivityEntity;
use Civi\Funding\Entity\ApplicationProcessEntityBundle;
use Civi\Funding\Entity\FundingCaseBundle;
use Civi\Funding\Entity\FundingCaseEntity;
use Civi\Funding\EntityFactory\ApplicationProcessFactory;
use Civi\Funding\EntityFactory\FundingCaseBundleFactory;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessCreatedEvent;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessPreCreateEvent;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessPreUpdateEvent;
use Civi\Funding\Event\ApplicationProcess\ApplicationProcessUpdatedEvent;
use Civi\Funding\Fixtures\ApplicationProcessFixture;
use Civi\Funding\Fixtures\ContactFixture;
use Civi\Funding\Fixtures\FundingCaseBundleFixture;
use Civi\Funding\Fixtures\FundingCaseContactRelationFixture;
use Civi\Funding\Fixtures\FundingCaseFixture;
use Civi\Funding\Fixtures\FundingCaseTypeFixture;
use Civi\Funding\Fixtures\FundingProgramFixture;
use Civi\Funding\FundingCase\FundingCaseManager;
use Civi\Funding\Mock\Form\ValidatedApplicationDataMock;
use Civi\Funding\Util\RequestTestUtil;
use Civi\RemoteTools\Api4\Api4;
use Civi\RemoteTools\Api4\Query\Comparison;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Bridge\PhpUnit\ClockMock;

/**
 * @covers \Civi\Funding\ApplicationProcess\ApplicationProcessManager
 * @covers \Civi\Funding\Event\ApplicationProcess\ApplicationProcessPreCreateEvent
 * @covers \Civi\Funding\Event\ApplicationProcess\ApplicationProcessCreatedEvent
 * @covers \Civi\Funding\Event\ApplicationProcess\ApplicationProcessPreUpdateEvent
 * @covers \Civi\Funding\Event\ApplicationProcess\ApplicationProcessUpdatedEvent
 *
 * @group headless
 */
final class ApplicationProcessManagerTest extends AbstractFundingHeadlessTestCase {

  private MockObject&ApplicationProcessActivityManager $activityManagerMock;

  private ApplicationProcessCreator&MockObject $applicationProcessCreatorMock;

  private ApplicationProcessManager $applicationProcessManager;

  private CiviEventDispatcherInterface&MockObject $eventDispatcherMock;

  private FundingCaseManager&MockObject $fundingCaseManagerMock;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();
    ClockMock::register(__CLASS__);
    ClockMock::withClockMock(1234567);
  }

  protected function setUp(): void {
    parent::setUp();
    $this->activityManagerMock = $this->createMock(ApplicationProcessActivityManager::class);
    $this->applicationProcessCreatorMock = $this->createMock(ApplicationProcessCreator::class);
    $this->eventDispatcherMock = $this->createMock(CiviEventDispatcherInterface::class);
    $this->fundingCaseManagerMock = $this->createMock(FundingCaseManager::class);
    $this->applicationProcessManager = new ApplicationProcessManager(
      $this->activityManagerMock,
      new Api4(),
      $this->applicationProcessCreatorMock,
      $this->eventDispatcherMock,
      $this->fundingCaseManagerMock,
    );
  }

  public function testCountByFundingCaseId(): void {
    $contact = ContactFixture::addIndividual();
    $fundingCase = $this->createFundingCase();

    RequestTestUtil::mockInternalRequest($contact['id']);
    ApplicationProcessFixture::addFixture($fundingCase->getId());
    static::assertSame(0, $this->applicationProcessManager->countByFundingCaseId($fundingCase->getId()));

    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);
    static::assertSame(1, $this->applicationProcessManager->countByFundingCaseId($fundingCase->getId()));
  }

  public function testCreate(): void {
    $fundingCaseBundle = FundingCaseBundleFixture::create();

    $this->eventDispatcherMock->expects(static::exactly(2))->method('dispatch')
      ->willReturnCallback(function (string $eventName, $event) use ($fundingCaseBundle) {
        static $calls = 0;
        ++$calls;
        if (1 === $calls) {
          static::assertSame(ApplicationProcessPreCreateEvent::class, $eventName);
          static::assertInstanceOf(ApplicationProcessPreCreateEvent::class, $event);
          static::assertSame($fundingCaseBundle->getFundingCase(), $event->getFundingCase());
          static::assertSame($fundingCaseBundle->getFundingCaseType(), $event->getFundingCaseType());
          static::assertSame($fundingCaseBundle->getFundingProgram(), $event->getFundingProgram());

          $event->getApplicationProcess()
            ->setIsInWork(TRUE)
            ->setIsWithdrawn(FALSE)
            ->setIsRejected(FALSE);
        }
        else {
          static::assertSame(ApplicationProcessCreatedEvent::class, $eventName);
          static::assertInstanceOf(ApplicationProcessCreatedEvent::class, $event);
          static::assertSame($fundingCaseBundle->getFundingCase(), $event->getFundingCase());
          static::assertSame($fundingCaseBundle->getFundingCaseType(), $event->getFundingCaseType());
          static::assertSame($fundingCaseBundle->getFundingProgram(), $event->getFundingProgram());
        }
      });

    $validatedData = new ValidatedApplicationDataMock();

    $createdApplicationProcess = ApplicationProcessFactory::createApplicationProcess([
      'id' => NULL,
      'identifier' => 'test',
      'funding_case_id' => $fundingCaseBundle->getFundingCase()->getId(),
    ]);
    $this->applicationProcessCreatorMock->method('create')
      ->with($fundingCaseBundle, $validatedData)
      ->willReturnCallback(function () use ($fundingCaseBundle, $createdApplicationProcess) {
        return new ApplicationProcessEntityBundle(
          $createdApplicationProcess,
          $fundingCaseBundle->getFundingCase(),
          $fundingCaseBundle->getFundingCaseType(),
          $fundingCaseBundle->getFundingProgram()
        );
      });

    $createdApplicationProcessValues = $createdApplicationProcess->toArray();
    $applicationProcessBundle = $this->applicationProcessManager->create(
      $fundingCaseBundle, $validatedData
    );

    $applicationProcess = $applicationProcessBundle->getApplicationProcess();
    static::assertGreaterThan(0, $applicationProcess->getId());
    $applicationProcessValues = $applicationProcess->toArray();
    static::assertNotEmpty($applicationProcessValues['identifier']);
    static::assertEquals(
      ['id' => $applicationProcess->getId()] + $createdApplicationProcessValues,
      $applicationProcessValues
    );
  }

  public function testDelete(): void {
    $applicationProcessBundle = $this->createApplicationProcessBundle();
    // We need any permission so the get action automatically performed by CiviCRM will return the application process
    $contact = ContactFixture::addIndividual();
    FundingCaseContactRelationFixture::addContact(
      $contact['id'],
      $applicationProcessBundle->getFundingCase()->getId(),
      ['test_permission']
    );

    RequestTestUtil::mockInternalRequest($contact['id']);
    $this->applicationProcessManager->delete($applicationProcessBundle);

    $action = (new DAOGetAction(FundingApplicationProcess::getEntityName(), 'delete'))
      ->addWhere('id', '=', $applicationProcessBundle->getApplicationProcess()->getId());
    static::assertCount(0, $action->execute());
  }

  public function testGet(): void {
    $contact = ContactFixture::addIndividual();
    $fundingCase = $this->createFundingCase();

    $applicationProcess = ApplicationProcessFixture::addFixture($fundingCase->getId());
    RequestTestUtil::mockInternalRequest($contact['id']);
    static::assertNull($this->applicationProcessManager->get($applicationProcess->getId()));

    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);
    $this->clearCache();
    static::assertNotNull($this->applicationProcessManager->get($applicationProcess->getId()));

    static::assertNull($this->applicationProcessManager->get($applicationProcess->getId() + 1));
  }

  public function testGetAmountEligibleByFundingCaseId(): void {
    $contact = ContactFixture::addIndividual();
    $fundingCase1 = $this->createFundingCase();
    $fundingCase2 = $this->createFundingCase();

    ApplicationProcessFixture::addFixture($fundingCase1->getId(), ['amount_eligible' => 1.11]);
    ApplicationProcessFixture::addFixture($fundingCase1->getId(), ['amount_eligible' => 2.22]);

    ApplicationProcessFixture::addFixture($fundingCase2->getId(), ['amount_eligible' => 100.0]);
    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase2->getId(), ['test_permission']);

    RequestTestUtil::mockInternalRequest($contact['id']);
    static::assertSame(0.0, $this->applicationProcessManager->getAmountEligibleByFundingCaseId($fundingCase1->getId()));
    static::assertSame(
      100.0,
      $this->applicationProcessManager->getAmountEligibleByFundingCaseId($fundingCase2->getId())
    );

    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase1->getId(), ['test_permission']);
    $this->clearCache();
    static::assertSame(
      3.33,
      $this->applicationProcessManager->getAmountEligibleByFundingCaseId($fundingCase1->getId())
    );

    static::assertSame(
      0.0,
      $this->applicationProcessManager->getAmountEligibleByFundingCaseId($fundingCase2->getId() + 1)
    );
  }

  public function testGetBundle(): void {
    $contact = ContactFixture::addIndividual();
    $fundingCase = $this->createFundingCase();

    $applicationProcess = ApplicationProcessFixture::addFixture($fundingCase->getId());
    RequestTestUtil::mockInternalRequest($contact['id']);
    static::assertNull($this->applicationProcessManager->getBundle($applicationProcess->getId()));

    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);
    $this->clearCache();
    $this->fundingCaseManagerMock->expects(static::once())->method('getBundle')
      ->with($fundingCase->getId())
      ->willReturn(FundingCaseBundleFactory::create());
    static::assertNotNull($this->applicationProcessManager->getBundle($applicationProcess->getId()));
  }

  public function testGetBundleForObject(): void {
    $contact = ContactFixture::addIndividual();
    $fundingCaseBundle = FundingCaseBundleFixture::create();
    $fundingCase = $fundingCaseBundle->getFundingCase();
    $applicationProcess = ApplicationProcessFixture::addFixture($fundingCase->getId());

    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);
    $this->fundingCaseManagerMock->expects(static::once())->method('getBundle')
      ->with($applicationProcess->getFundingCaseId())
      ->willReturn($fundingCaseBundle);

    static::assertEquals(
      new ApplicationProcessEntityBundle(
        $applicationProcess,
        $fundingCaseBundle->getFundingCase(),
        $fundingCaseBundle->getFundingCaseType(),
        $fundingCaseBundle->getFundingProgram()
      ),
      $this->applicationProcessManager->getBundleForObject($applicationProcess)
    );
  }

  public function testGetCustomFields(): void {
    // Creating custom groups and custom fields changes the DB schema and thus flushes the transaction.
    \Civi\Core\Transaction\Manager::singleton()->forceRollback();

    $customGroup = CustomGroup::create(FALSE)
      ->setValues([
        'name' => 'application_process_custom_group',
        'title' => 'ApplicationProcess Custom Group',
        'extends' => 'FundingApplicationProcess',
      ])->execute()->single();

    try {
      $customField = CustomField::create(FALSE)
        ->setValues([
          'custom_group_id.name' => 'application_process_custom_group',
          'name' => 'foo',
          'label' => 'Foo Test',
          'data_type' => 'String',
          'html_type' => 'Text',
        ])->execute()->single();

      \Civi\Core\Transaction\Manager::singleton()->inc();
      \Civi\Core\Transaction\Manager::singleton()->getFrame()->setRollbackOnly();

      $contact = ContactFixture::addIndividual();
      $fundingCase = $this->createFundingCase();

      $applicationProcess = ApplicationProcessFixture::addFixture($fundingCase->getId());
      RequestTestUtil::mockInternalRequest($contact['id']);
      FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);

      FundingApplicationProcess::update(FALSE)
        ->addValue('application_process_custom_group.foo', 'bar')
        ->addWhere('id', '=', $applicationProcess->getId())
        ->execute();

      static::assertSame(
        ['application_process_custom_group.foo' => 'bar'],
        $this->applicationProcessManager->getCustomFields($applicationProcess)
      );
    }
    finally {
      \Civi\Core\Transaction\Manager::singleton()->forceRollback();

      if (isset($customField)) {
        CustomField::delete(FALSE)->addWhere('id', '=', $customField['id'])->execute();
      }

      CustomGroup::delete(FALSE)->addWhere('id', '=', $customGroup['id'])->execute();

      // There needs to be an open transaction to prevent an error when the CiviCRM test listener tries to rollback a
      // transaction.
      \Civi\Core\Transaction\Manager::singleton()->inc();
      \Civi\Core\Transaction\Manager::singleton()->getFrame()->setRollbackOnly();
    }
  }

  public function testGetBy(): void {
    $contact = ContactFixture::addIndividual();
    RequestTestUtil::mockInternalRequest($contact['id']);
    $fundingCase1 = $this->createFundingCase();
    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase1->getId(), ['test_permission']);
    $fundingCase2 = $this->createFundingCase(
      $fundingCase1->getFundingProgramId(),
      $fundingCase1->getFundingCaseTypeId(),
    );
    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase2->getId(), ['test_permission']);

    $applicationProcess1 = ApplicationProcessFixture::addFixture(
      $fundingCase1->getId(),
      ['identifier' => 'test1', 'title' => 'Application1'],
    );
    $applicationProcess1->setValues($applicationProcess1->toArray());
    $applicationProcess2 = ApplicationProcessFixture::addFixture(
      $fundingCase2->getId(),
      ['identifier' => 'test2', 'title' => 'Application2'],
    );
    $applicationProcess2->setValues($applicationProcess2->toArray());

    static::assertEquals(
      [$applicationProcess1],
      $this->applicationProcessManager->getBy(Comparison::new('id', '=', $applicationProcess1->getId()))
    );
    static::assertEquals(
      [$applicationProcess1, $applicationProcess2],
      $this->applicationProcessManager->getBy(
        Comparison::new('funding_case_id.funding_program_id', '=', $fundingCase1->getFundingProgramId())
      )
    );
    static::assertSame(
      [],
      $this->applicationProcessManager->getBy(Comparison::new('funding_case_id', '=', $fundingCase2->getId() + 1))
    );
  }

  public function testGetByFundingCaseId(): void {
    $contact = ContactFixture::addIndividual();
    RequestTestUtil::mockInternalRequest($contact['id']);
    $fundingCase1 = $this->createFundingCase();
    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase1->getId(), ['test_permission']);
    $fundingCase2 = $this->createFundingCase(
      $fundingCase1->getFundingProgramId(),
      $fundingCase1->getFundingCaseTypeId(),
    );
    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase2->getId(), ['test_permission']);

    $applicationProcess1 = ApplicationProcessFixture::addFixture(
      $fundingCase1->getId(),
      ['identifier' => 'test1', 'title' => 'Application1'],
    );
    $applicationProcess1->setValues($applicationProcess1->toArray());
    $applicationProcess2 = ApplicationProcessFixture::addFixture(
      $fundingCase2->getId(),
      ['identifier' => 'test2', 'title' => 'Application2'],
    );
    $applicationProcess2->setValues($applicationProcess2->toArray());

    static::assertEquals(
      [$applicationProcess1->getId() => $applicationProcess1],
      $this->applicationProcessManager->getByFundingCaseId($fundingCase1->getId())
    );
    static::assertEquals(
      [$applicationProcess2->getId() => $applicationProcess2],
      $this->applicationProcessManager->getByFundingCaseId($fundingCase2->getId())
    );
    static::assertSame([], $this->applicationProcessManager->getByFundingCaseId($fundingCase2->getId() + 1));
  }

  public function testGetFirstByFundingCaseId(): void {
    $contact = ContactFixture::addIndividual();
    $fundingCase = $this->createFundingCase();
    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);

    RequestTestUtil::mockInternalRequest($contact['id']);
    $firstApplicationProcess = $this->applicationProcessManager->getFirstByFundingCaseId($fundingCase->getId());
    static::assertNull($firstApplicationProcess);

    $applicationProcess = ApplicationProcessFixture::addFixture($fundingCase->getId());
    $firstApplicationProcess = $this->applicationProcessManager->getFirstByFundingCaseId($fundingCase->getId());
    static::assertNotNull($firstApplicationProcess);
    static::assertEquals($applicationProcess, $firstApplicationProcess);

    ApplicationProcessFixture::addFixture($fundingCase->getId(), ['title' => 'Title2', 'identifier' => 'test2']);
    $firstApplicationProcess = $this->applicationProcessManager->getFirstByFundingCaseId($fundingCase->getId());
    static::assertNotNull($firstApplicationProcess);
    static::assertEquals($applicationProcess->toArray(), $firstApplicationProcess->toArray());
  }

  public function testGetStatusListByFundingCaseId(): void {
    $contact = ContactFixture::addIndividual();
    $fundingCase = $this->createFundingCase();

    $applicationProcess1 = ApplicationProcessFixture::addFixture($fundingCase->getId());
    RequestTestUtil::mockInternalRequest($contact['id']);
    static::assertSame([], $this->applicationProcessManager->getStatusListByFundingCaseId($fundingCase->getId()));

    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);
    $this->clearCache();
    static::assertEquals(
      [$applicationProcess1->getId() => $applicationProcess1->getFullStatus()],
      $this->applicationProcessManager->getStatusListByFundingCaseId($fundingCase->getId())
    );

    $applicationProcess2 = ApplicationProcessFixture::addFixture($fundingCase->getId(), [
      'identifier' => 'test2',
      'status' => 'abc',
    ]);
    static::assertEquals(
      [
        $applicationProcess1->getId() => $applicationProcess1->getFullStatus(),
        $applicationProcess2->getId() => $applicationProcess2->getFullStatus(),
      ],
      $this->applicationProcessManager->getStatusListByFundingCaseId($fundingCase->getId())
    );

    static::assertSame([], $this->applicationProcessManager->getStatusListByFundingCaseId($fundingCase->getId() + 1));
  }

  public function testUpdate(): void {
    $contact = ContactFixture::addIndividual();
    $fundingProgram = FundingProgramFixture::addFixture();
    $fundingCaseType = FundingCaseTypeFixture::addFixture();
    $fundingCase = $this->createFundingCase($fundingProgram->getId(), $fundingCaseType->getId());
    RequestTestUtil::mockInternalRequest($contact['id']);
    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);

    $applicationProcess = ApplicationProcessFixture::addFixture($fundingCase->getId());
    $applicationProcessBundle = new ApplicationProcessEntityBundle(
      $applicationProcess,
      $fundingCase,
      $fundingCaseType,
      $fundingProgram
    );
    $previousApplicationProcessBundle = new ApplicationProcessEntityBundle(
      clone $applicationProcess,
      $fundingCase,
      $fundingCaseType,
      $fundingProgram
    );

    $this->fundingCaseManagerMock->expects(static::once())->method('getBundle')
      ->with($fundingCase->getId())
      ->willReturn(new FundingCaseBundle($fundingCase, $fundingCaseType, $fundingProgram));

    $dispatchSeries = [
      [
        ApplicationProcessPreUpdateEvent::class,
        new ApplicationProcessPreUpdateEvent($previousApplicationProcessBundle, $applicationProcessBundle),
      ],
      [
        ApplicationProcessUpdatedEvent::class,
        new ApplicationProcessUpdatedEvent($previousApplicationProcessBundle, $applicationProcessBundle),
      ],
    ];
    $this->eventDispatcherMock->expects(static::exactly(2))->method('dispatch')
      ->willReturnCallback(function (...$args) use (&$dispatchSeries) {
        static::assertEquals(array_shift($dispatchSeries), $args);
      });

    $applicationProcess->setTitle('New title');
    $this->applicationProcessManager->update($applicationProcessBundle);
    static::assertSame(time(), $applicationProcess->getModificationDate()->getTimestamp());
  }

  public function testUpdatePreviousStatus(): void {
    $contact = ContactFixture::addIndividual();
    $fundingProgram = FundingProgramFixture::addFixture();
    $fundingCaseType = FundingCaseTypeFixture::addFixture();
    $fundingCase = $this->createFundingCase($fundingProgram->getId(), $fundingCaseType->getId());
    RequestTestUtil::mockInternalRequest($contact['id']);
    FundingCaseContactRelationFixture::addContact($contact['id'], $fundingCase->getId(), ['test_permission']);

    $applicationProcess = ApplicationProcessFixture::addFixture($fundingCase->getId());
    $applicationProcessBundle = new ApplicationProcessEntityBundle(
      $applicationProcess,
      $fundingCase,
      $fundingCaseType,
      $fundingProgram
    );

    $this->activityManagerMock->expects(static::once())->method('getLastByApplicationProcessAndType')
      ->with($applicationProcess->getId(), ActivityTypeNames::FUNDING_APPLICATION_STATUS_CHANGE)
      ->willReturn(ActivityEntity::fromArray([
        'activity_type_id' => 123,
        'subject' => 'test',
        'funding_application_status_change.from_status' => 'previous_status',
      ]));

    $this->fundingCaseManagerMock->expects(static::once())->method('getBundle')
      ->with($fundingCase->getId())
      ->willReturn(new FundingCaseBundle($fundingCase, $fundingCaseType, $fundingProgram));

    $this->eventDispatcherMock->expects(static::exactly(2))->method('dispatch');

    $applicationProcess->setStatus('@previous');
    $this->applicationProcessManager->update($applicationProcessBundle);
    static::assertSame('previous_status', $applicationProcess->getStatus());
    static::assertSame(time(), $applicationProcess->getModificationDate()->getTimestamp());
  }

  private function createApplicationProcessBundle(): ApplicationProcessEntityBundle {
    $fundingProgram = FundingProgramFixture::addFixture();
    $fundingCaseType = FundingCaseTypeFixture::addFixture();
    $fundingCase = $this->createFundingCase($fundingProgram->getId(), $fundingCaseType->getId());
    $applicationProcess = ApplicationProcessFixture::addFixture($fundingCase->getId());

    return new ApplicationProcessEntityBundle($applicationProcess, $fundingCase, $fundingCaseType, $fundingProgram);
  }

  private function createFundingCase(?int $fundingProgramId = NULL, ?int $fundingCaseTypeId = NULL): FundingCaseEntity {
    $fundingProgramId ??= FundingProgramFixture::addFixture()->getId();
    $fundingCaseTypeId ??= FundingCaseTypeFixture::addFixture()->getId();
    $recipientContact = ContactFixture::addOrganization();
    $creationContact = ContactFixture::addIndividual(['first_name' => 'creation', 'last_name' => 'contact']);

    return FundingCaseFixture::addFixture(
      $fundingProgramId,
      $fundingCaseTypeId,
      $recipientContact['id'],
      $creationContact['id'],
    );
  }

}
