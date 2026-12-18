<?php

declare(strict_types=1);

namespace StageArt\Tests\Application\Production;

use PHPUnit\Framework\TestCase;
use StageArt\Application\Organization\OrganizationAuthorizationService;
use StageArt\Application\Production\CreateProductionCommand;
use StageArt\Application\Production\CreateProductionUseCase;
use StageArt\Application\Production\PrimaryManagerNotEligibleException;
use StageArt\Application\Production\ProductionAccessDeniedException;
use StageArt\Application\Production\ProductionSlugAlreadyTakenException;
use StageArt\Application\Project\ProjectNotFoundException;
use StageArt\Domain\Membership\Membership;
use StageArt\Domain\Role\RoleKey;
use StageArt\Domain\Organization\Organization;
use StageArt\Domain\Organization\OrganizationName;
use StageArt\Domain\Person\Person;
use StageArt\Domain\Production\ProductionId;
use StageArt\Domain\Project\Project;
use StageArt\Domain\Project\ProjectId;
use StageArt\Domain\UserAccount\UserAccount;
use StageArt\Tests\Support\InMemoryMembershipRepository;
use StageArt\Tests\Support\InMemoryOrganizationRepository;
use StageArt\Tests\Support\InMemoryPersonRepository;
use StageArt\Tests\Support\InMemoryProductionRepository;
use StageArt\Tests\Support\InMemoryProjectRepository;
use StageArt\Tests\Support\InMemoryTransactionManager;
use StageArt\Tests\Support\InMemoryUserAccountRepository;

final class CreateProductionUseCaseTest extends TestCase
{
    private InMemoryOrganizationRepository $organizations;
    private InMemoryPersonRepository $people;
    private InMemoryMembershipRepository $memberships;
    private InMemoryProjectRepository $projects;
    private InMemoryUserAccountRepository $userAccounts;
    private InMemoryProductionRepository $productions;
    private OrganizationAuthorizationService $authorization;
    private CreateProductionUseCase $useCase;

    protected function setUp(): void
    {
        $this->organizations = new InMemoryOrganizationRepository();
        $this->people = new InMemoryPersonRepository();
        $this->memberships = new InMemoryMembershipRepository();
        $this->projects = new InMemoryProjectRepository();
        $this->userAccounts = new InMemoryUserAccountRepository();
        $this->productions = new InMemoryProductionRepository();
        $this->authorization = new OrganizationAuthorizationService($this->people, $this->memberships);

        $this->useCase = new CreateProductionUseCase(
            $this->productions,
            $this->projects,
            $this->memberships,
            $this->userAccounts,
            $this->authorization,
            new InMemoryTransactionManager()
        );
    }

    /**
     * @return array{0: Organization, 1: Project, 2: Person} Owner Person, seeded as Organization Owner and given an ACTIVE UserAccount.
     */
    private function givenOrganizationWithOwnerAndProject(int $ownerWordPressUserId): array
    {
        $organization = Organization::create(new OrganizationName('Theatre Co'));
        $this->organizations->save($organization);

        $owner = Person::create($ownerWordPressUserId);
        $this->people->save($owner);
        $this->memberships->save(Membership::createOwnerMembership($organization->id(), $owner->id()));
        $this->userAccounts->save(UserAccount::create($owner->id()));

        $project = Project::create($organization->id(), 'Spring Season');
        $this->projects->save($project);

        return [$organization, $project, $owner];
    }

    public function test_owner_can_create_production_with_eligible_primary_manager(): void
    {
        [$organization, $project, $owner] = $this->givenOrganizationWithOwnerAndProject(1);

        $result = $this->useCase->execute(new CreateProductionCommand(1, $project->id()->toString(), 'Autumn Play', 'autumn-play', $owner->id()->toString()));

        $this->assertSame('Autumn Play', $result->name);
        $this->assertSame('PLANNING', $result->status);
        $this->assertTrue($result->isPrimaryManager);
        $this->assertNull($result->titleHeading);

        $production = $this->productions->findById(ProductionId::fromString($result->id));
        $this->assertNotNull($production);
        $this->assertTrue($production->primaryManagerPersonId()->equals($owner->id()));
    }

    public function test_owner_can_create_production_with_an_initial_title_heading(): void
    {
        [, $project, $owner] = $this->givenOrganizationWithOwnerAndProject(1);

        $result = $this->useCase->execute(new CreateProductionCommand(
            1,
            $project->id()->toString(),
            'Autumn Play',
            'autumn-play-2',
            $owner->id()->toString(),
            '旗揚げ公演'
        ));

        $this->assertSame('旗揚げ公演', $result->titleHeading);
    }

    public function test_creation_fails_for_a_non_owner_member(): void
    {
        [, $project] = $this->givenOrganizationWithOwnerAndProject(1);

        $member = Person::create(2);
        $this->people->save($member);
        $this->memberships->save(Membership::create($project->organizationId(), $member->id(), RoleKey::member()));
        $this->userAccounts->save(UserAccount::create($member->id()));

        $this->expectException(ProductionAccessDeniedException::class);

        $this->useCase->execute(new CreateProductionCommand(2, $project->id()->toString(), 'Autumn Play', 'autumn-play-3', $member->id()->toString()));
    }

    public function test_creation_fails_for_a_nonexistent_project(): void
    {
        [, , $owner] = $this->givenOrganizationWithOwnerAndProject(1);

        $this->expectException(ProjectNotFoundException::class);

        $this->useCase->execute(new CreateProductionCommand(
            1,
            ProjectId::generate()->toString(),
            'Autumn Play',
            'autumn-play-4',
            $owner->id()->toString()
        ));
    }

    public function test_creation_fails_when_primary_manager_has_no_membership(): void
    {
        [, $project, $owner] = $this->givenOrganizationWithOwnerAndProject(1);

        $outsider = Person::create(99);
        $this->people->save($outsider);
        $this->userAccounts->save(UserAccount::create($outsider->id()));
        // Deliberately no Membership for $outsider in this Organization.

        $this->expectException(PrimaryManagerNotEligibleException::class);

        $this->useCase->execute(new CreateProductionCommand(1, $project->id()->toString(), 'Autumn Play', 'autumn-play-5', $outsider->id()->toString()));
    }

    public function test_creation_fails_when_primary_manager_has_no_user_account(): void
    {
        [, $project] = $this->givenOrganizationWithOwnerAndProject(1);

        $memberWithoutAccount = Person::create(3);
        $this->people->save($memberWithoutAccount);
        $this->memberships->save(Membership::create(
            $project->organizationId(),
            $memberWithoutAccount->id(),
            RoleKey::member()
        ));
        // Deliberately no UserAccount for $memberWithoutAccount.

        $this->expectException(PrimaryManagerNotEligibleException::class);

        $this->useCase->execute(new CreateProductionCommand(
            1,
            $project->id()->toString(),
            'Autumn Play',
            'autumn-play-6',
            $memberWithoutAccount->id()->toString()
        ));
    }

    public function test_creation_fails_when_primary_manager_user_account_is_suspended(): void
    {
        [, $project] = $this->givenOrganizationWithOwnerAndProject(1);

        $memberWithSuspendedAccount = Person::create(4);
        $this->people->save($memberWithSuspendedAccount);
        $this->memberships->save(Membership::create(
            $project->organizationId(),
            $memberWithSuspendedAccount->id(),
            RoleKey::member()
        ));
        $suspendedAccount = UserAccount::create($memberWithSuspendedAccount->id());
        $suspendedAccount->suspend();
        $this->userAccounts->save($suspendedAccount);

        $this->expectException(PrimaryManagerNotEligibleException::class);

        $this->useCase->execute(new CreateProductionCommand(
            1,
            $project->id()->toString(),
            'Autumn Play',
            'autumn-play-7',
            $memberWithSuspendedAccount->id()->toString()
        ));
    }

    public function test_creating_with_an_already_taken_slug_is_rejected(): void
    {
        [, $project, $owner] = $this->givenOrganizationWithOwnerAndProject(1);

        $this->useCase->execute(new CreateProductionCommand(
            1,
            $project->id()->toString(),
            'First Show',
            'shared-production-slug',
            $owner->id()->toString()
        ));

        $this->expectException(ProductionSlugAlreadyTakenException::class);

        $this->useCase->execute(new CreateProductionCommand(
            1,
            $project->id()->toString(),
            'Second Show',
            'shared-production-slug',
            $owner->id()->toString()
        ));
    }

    public function test_created_production_carries_its_slug_and_is_unpublished(): void
    {
        [, $project, $owner] = $this->givenOrganizationWithOwnerAndProject(1);

        $result = $this->useCase->execute(new CreateProductionCommand(
            1,
            $project->id()->toString(),
            'Autumn Play',
            'autumn-play-8',
            $owner->id()->toString()
        ));

        $this->assertSame('autumn-play-8', $result->slug);
        $this->assertNull($result->publishedAt);
    }

    // --- D-4 (PO決定 2026-12-02): an Organization Manager creates Productions like the Owner ---

    /** An ACTIVE Person of the Organization with the given Role and an ACTIVE UserAccount. */
    private function givenMember(Project $project, int $wordPressUserId, RoleKey $role): Person
    {
        $person = Person::create($wordPressUserId);
        $this->people->save($person);
        $this->memberships->save(Membership::create($project->organizationId(), $person->id(), $role));
        $this->userAccounts->save(UserAccount::create($person->id()));

        return $person;
    }

    public function test_organization_manager_can_create_production_as_its_primary_manager(): void
    {
        [, $project] = $this->givenOrganizationWithOwnerAndProject(1);
        $manager = $this->givenMember($project, 2, RoleKey::organizationManager());

        $result = $this->useCase->execute(new CreateProductionCommand(2, $project->id()->toString(), 'Winter Play', 'winter-play', $manager->id()->toString(), '第2回公演'));

        $this->assertSame('Winter Play', $result->name);
        $this->assertSame('winter-play', $result->slug);
        $this->assertSame('第2回公演', $result->titleHeading);
        $this->assertSame('PLANNING', $result->status);
        $this->assertNull($result->publishedAt);
        $this->assertTrue($result->isPrimaryManager);

        $production = $this->productions->findById(ProductionId::fromString($result->id));
        $this->assertNotNull($production);
        $this->assertTrue($production->projectId()->equals($project->id()), 'Created in the Project that was chosen');
        $this->assertTrue($production->primaryManagerPersonId()->equals($manager->id()));
    }

    public function test_organization_manager_can_name_another_eligible_member_as_primary_manager(): void
    {
        [, $project, $owner] = $this->givenOrganizationWithOwnerAndProject(1);
        $this->givenMember($project, 2, RoleKey::organizationManager());

        $result = $this->useCase->execute(new CreateProductionCommand(2, $project->id()->toString(), 'Winter Play', 'winter-play-2', $owner->id()->toString()));

        $this->assertFalse($result->isPrimaryManager);
        $production = $this->productions->findById(ProductionId::fromString($result->id));
        $this->assertTrue($production->primaryManagerPersonId()->equals($owner->id()));
    }

    public function test_organization_manager_is_held_to_the_same_primary_manager_rules(): void
    {
        [, $project] = $this->givenOrganizationWithOwnerAndProject(1);
        $this->givenMember($project, 2, RoleKey::organizationManager());
        $outsider = Person::create(3);
        $this->people->save($outsider);
        $this->userAccounts->save(UserAccount::create($outsider->id()));

        try {
            $this->useCase->execute(new CreateProductionCommand(2, $project->id()->toString(), 'Winter Play', 'winter-play-3', $outsider->id()->toString()));
            $this->fail('A PrimaryManager without a Membership must be refused.');
        } catch (PrimaryManagerNotEligibleException $exception) {
            $this->assertSame([], $this->productions->findByProjectIds([$project->id()]));
        }
    }

    public function test_organization_manager_of_another_organization_cannot_create_here(): void
    {
        [, $project] = $this->givenOrganizationWithOwnerAndProject(1);

        $otherOrganization = Organization::create(new OrganizationName('Other Co'));
        $this->organizations->save($otherOrganization);
        $otherProject = Project::create($otherOrganization->id(), 'Other Season');
        $this->projects->save($otherProject);
        $manager = $this->givenMember($otherProject, 2, RoleKey::organizationManager());

        $this->expectException(ProductionAccessDeniedException::class);

        $this->useCase->execute(new CreateProductionCommand(2, $project->id()->toString(), 'Winter Play', 'winter-play-4', $manager->id()->toString()));
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public function peopleWhoMayNotCreate(): array
    {
        return [
            'a plain MEMBER' => [RoleKey::MEMBER],
            'a member holding a Production role key' => [RoleKey::ACCOUNTING_MANAGER],
            'a Person with no Membership' => [null],
        ];
    }

    /**
     * @dataProvider peopleWhoMayNotCreate
     */
    public function test_creation_is_refused_for_anyone_but_the_owner_or_an_organization_manager(?string $role): void
    {
        [, $project, $owner] = $this->givenOrganizationWithOwnerAndProject(1);

        if ($role !== null) {
            $this->givenMember($project, 2, RoleKey::fromString($role));
        } else {
            $this->people->save(Person::create(2));
        }

        try {
            $this->useCase->execute(new CreateProductionCommand(2, $project->id()->toString(), 'Winter Play', 'winter-play-5', $owner->id()->toString()));
            $this->fail('Creation must be refused.');
        } catch (ProductionAccessDeniedException $exception) {
            $this->assertSame([], $this->productions->findByProjectIds([$project->id()]), 'Nothing was created');
        }
    }

    public function test_a_membership_that_is_not_active_does_not_count_as_organization_manager(): void
    {
        [, $project, $owner] = $this->givenOrganizationWithOwnerAndProject(1);
        $requester = Person::create(2);
        $this->people->save($requester);
        $this->userAccounts->save(UserAccount::create($requester->id()));
        $pending = Membership::requestMembership($project->organizationId(), $requester->id());
        $pending->changeRole(RoleKey::organizationManager());
        $this->memberships->save($pending);

        $this->expectException(ProductionAccessDeniedException::class);

        $this->useCase->execute(new CreateProductionCommand(2, $project->id()->toString(), 'Winter Play', 'winter-play-6', $owner->id()->toString()));
    }
}
