<?php

declare(strict_types=1);

namespace StageArt\Application\OrganizationInvitation;

use StageArt\Application\Person\AmbiguousPersonEmailException;
use StageArt\Application\Person\FindPersonByEmailUseCase;
use StageArt\Domain\Membership\Membership;
use StageArt\Domain\Membership\MembershipRepositoryInterface;
use StageArt\Domain\OrganizationInvitation\OrganizationInvitation;
use StageArt\Domain\OrganizationInvitation\OrganizationInvitationRepositoryInterface;
use StageArt\Domain\Person\PersonId;
use StageArt\Domain\Role\RoleKey;
use Throwable;

/**
 * Mirrors ResolveParticipantInvitationUseCase's own shape: resolves
 * every outstanding OrganizationInvitation for `$email` once `$personId`
 * has just completed their own, ordinary registration. Called
 * internally only - never exposed as a REST endpoint.
 *
 * Unlike the Participant version, this does not need to re-authorize
 * through an existing "create" Use Case - creating a plain MEMBER
 * Membership carries no capability-gated authorization of its own
 * beyond "an OWNER/ORGANIZATION_MANAGER already approved this by
 * creating the invitation in the first place" (already checked once, at
 * CreateOrganizationInvitationUseCase time). A single failure is caught
 * and logged, never allowed to break the registration response this
 * runs inside of, and never allowed to stop other outstanding
 * invitations for the same email from resolving.
 *
 * Owner check (the same rule as ResolveParticipantInvitationUseCase): the
 * caller passes an address verified for `$personId`. Nothing is
 * registered - no Membership, and the invitation stays unconsumed - when
 * FindPersonByEmailUseCase finds that address to be a verified address of
 * ANOTHER Person, or of several. No owner found (null) does not prove
 * the address is nobody's - a Google-verified address may exist only on
 * the Google sign-in side, outside that search - so null is resolved.
 */
final class ResolveOrganizationInvitationUseCase
{
    private OrganizationInvitationRepositoryInterface $invitations;
    private MembershipRepositoryInterface $memberships;
    private FindPersonByEmailUseCase $findPersonByEmail;

    public function __construct(
        OrganizationInvitationRepositoryInterface $invitations,
        MembershipRepositoryInterface $memberships,
        FindPersonByEmailUseCase $findPersonByEmail
    ) {
        $this->invitations = $invitations;
        $this->memberships = $memberships;
        $this->findPersonByEmail = $findPersonByEmail;
    }

    public function execute(PersonId $personId, string $email): void
    {
        try {
            $owner = $this->findPersonByEmail->execute($email);
        } catch (AmbiguousPersonEmailException $exception) {
            return;
        }

        if ($owner !== null && $owner->id !== $personId->toString()) {
            return;
        }

        foreach ($this->invitations->findByEmail($email) as $invitation) {
            if (! $invitation->isUsable()) {
                continue;
            }

            try {
                $this->resolveOne($invitation, $personId);
            } catch (Throwable $exception) {
                error_log(sprintf(
                    '[StageArt OrganizationInvitation] failed to resolve invitation=%s for person=%s email=%s: %s',
                    $invitation->id()->toString(),
                    $personId->toString(),
                    $email,
                    $exception->getMessage()
                ));
            }
        }
    }

    private function resolveOne(OrganizationInvitation $invitation, PersonId $personId): void
    {
        $existingMembership = $this->memberships->findByOrganizationAndPerson($invitation->organizationId(), $personId);

        if ($existingMembership === null || ! $existingMembership->isActive()) {
            $membership = Membership::create($invitation->organizationId(), $personId, RoleKey::member(), $invitation->remarks());
            $this->memberships->save($membership);
        }

        $invitation->consume();
        $this->invitations->save($invitation);
    }
}
