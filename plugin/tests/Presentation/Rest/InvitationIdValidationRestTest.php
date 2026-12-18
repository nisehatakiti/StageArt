<?php

declare(strict_types=1);

namespace StageArt\Tests\Presentation\Rest;

use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use StageArt\Application\Organization\OrganizationAuthorizationService;
use StageArt\Application\OrganizationInvitation\CancelOrganizationInvitationUseCase;
use StageArt\Application\OrganizationInvitation\CreateOrganizationInvitationUseCase;
use StageArt\Application\OrganizationInvitation\GetMyOrganizationInvitationUseCase;
use StageArt\Application\OrganizationInvitation\GetOrganizationInvitationByTokenUseCase;
use StageArt\Application\OrganizationInvitation\ListOrganizationInvitationsUseCase;
use StageArt\Application\OrganizationInvitation\ResendOrganizationInvitationUseCase;
use StageArt\Domain\Membership\Membership;
use StageArt\Domain\Organization\Organization;
use StageArt\Domain\Organization\OrganizationName;
use StageArt\Domain\OrganizationInvitation\OrganizationInvitation;
use StageArt\Domain\OrganizationInvitation\OrganizationInvitationId;
use StageArt\Domain\ParticipantInvitation\ParticipantInvitationId;
use StageArt\Presentation\Rest\OrganizationInvitationRestController;
use StageArt\Presentation\Rest\ParticipantInvitationRestController;
use StageArt\Tests\Support\FakeOrganizationInvitationMailer;
use StageArt\Tests\Support\InMemoryOrganizationInvitationRepository;
use StageArt\Tests\Support\ParticipantConsentFixture;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * D-2 (PO決定 2026-12-02, 決定記録 付録B §4): the four manager routes
 * answer 422 for an {id} that is not a UUID and 404 for a well-formed id
 * that names no invitation. The invitee's own screens
 * (`GET /me/organization-invitations/{id}`, `GET /me/participant-invitations/{id}`)
 * keep answering 404 for both.
 */
final class InvitationIdValidationRestTest extends TestCase
{
    private const MALFORMED_IDS = ['not-a-uuid', '123', 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', "' OR 1=1 --"];

    private ParticipantConsentFixture $f;
    private Organization $organization;
    private InMemoryOrganizationInvitationRepository $organizationInvitations;
    private OrganizationInvitationRestController $organizationRoutes;
    private ParticipantInvitationRestController $participantRoutes;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../../Support/wordpress-rest-stubs.php';

        $this->f = new ParticipantConsentFixture();
        $f = $this->f;

        // WordPress user 1 is the fixture's Production PrimaryManager; make
        // them the Owner of the Organization the invitations belong to.
        $this->organization = Organization::create(new OrganizationName('Theatre Co'));
        $f->organizations->save($this->organization);
        $f->memberships->save(Membership::createOwnerMembership($this->organization->id(), $f->primaryManager->id()));

        $this->organizationInvitations = new InMemoryOrganizationInvitationRepository();
        $authorization = new OrganizationAuthorizationService($f->people, $f->memberships);
        $mailer = new FakeOrganizationInvitationMailer();
        $resend = new ResendOrganizationInvitationUseCase($this->organizationInvitations, $f->organizations, $authorization, $mailer);

        $this->organizationRoutes = new OrganizationInvitationRestController(
            new CreateOrganizationInvitationUseCase($f->organizations, $authorization, $f->findPersonByEmail(), $f->memberships, $this->organizationInvitations, $resend, $mailer),
            new ListOrganizationInvitationsUseCase($this->organizationInvitations, $f->organizations, $authorization),
            $resend,
            new CancelOrganizationInvitationUseCase($this->organizationInvitations, $f->organizations, $authorization),
            new GetOrganizationInvitationByTokenUseCase($this->organizationInvitations, $f->organizations),
            new GetMyOrganizationInvitationUseCase($f->verifier(), $this->organizationInvitations, $f->organizations, $f->memberships)
        );

        $this->participantRoutes = new ParticipantInvitationRestController(
            $f->createInvitation(),
            $f->listInvitations(),
            $f->resendInvitation(),
            $f->cancelInvitation(),
            $f->getMine()
        );

        $this->actAs($f->primaryManager->wordPressUserId());
    }

    private function actAs(int $wordPressUserId): void
    {
        $GLOBALS['stageart_test_wp'] = ['current_user' => $wordPressUserId];
    }

    /**
     * @param WP_REST_Response|WP_Error $result
     * @return array{0: int, 1: ?string}
     */
    private static function answer($result): array
    {
        if ($result instanceof WP_Error) {
            return [(int) $result->get_error_data()['status'], $result->get_error_code()];
        }

        return [$result->get_status(), null];
    }

    /**
     * @return array{0: int, 1: ?string}
     */
    private function call(string $route, string $id): array
    {
        $request = new WP_REST_Request(['id' => $id]);

        switch ($route) {
            case 'organization resend':
                return self::answer($this->organizationRoutes->resend($request));
            case 'organization cancel':
                return self::answer($this->organizationRoutes->cancel($request));
            case 'participant resend':
                return self::answer($this->participantRoutes->resend($request));
            case 'participant cancel':
                return self::answer($this->participantRoutes->cancel($request));
        }

        throw new \LogicException("Unknown route {$route}");
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public function managerRoutes(): array
    {
        return [
            'POST /organization-invitations/{id}/resend' => ['organization resend', 'stageart_organization_invitation_id_invalid', 'stageart_organization_invitation_not_found'],
            'POST /organization-invitations/{id}/cancel' => ['organization cancel', 'stageart_organization_invitation_id_invalid', 'stageart_organization_invitation_not_found'],
            'POST /participant-invitations/{id}/resend' => ['participant resend', 'stageart_participant_invitation_id_invalid', 'stageart_participant_invitation_not_found'],
            'POST /participant-invitations/{id}/cancel' => ['participant cancel', 'stageart_participant_invitation_id_invalid', 'stageart_participant_invitation_not_found'],
        ];
    }

    /**
     * @dataProvider managerRoutes
     */
    public function test_an_id_that_is_not_a_uuid_is_422(string $route, string $invalidCode): void
    {
        foreach (self::MALFORMED_IDS as $id) {
            $this->assertSame([422, $invalidCode], $this->call($route, $id), "id {$id}");
        }
    }

    /**
     * @dataProvider managerRoutes
     */
    public function test_a_well_formed_id_that_names_no_invitation_is_404(string $route, string $invalidCode, string $notFoundCode): void
    {
        $unknown = strpos($route, 'organization') === 0
            ? OrganizationInvitationId::generate()->toString()
            : ParticipantInvitationId::generate()->toString();

        $this->assertSame([404, $notFoundCode], $this->call($route, $unknown));
    }

    /**
     * @dataProvider managerRoutes
     */
    public function test_an_existing_invitation_still_succeeds(string $route): void
    {
        $id = strpos($route, 'organization') === 0
            ? $this->organizationInvitation('invitee@example.com')->id()->toString()
            : $this->f->invitation('invitee@example.com')->id()->toString();

        $this->assertSame([200, null], $this->call($route, $id));
    }

    /**
     * @dataProvider managerRoutes
     */
    public function test_the_format_check_does_not_change_the_other_refusals(string $route): void
    {
        // Someone who may not manage the invitation still gets the existing 403 for a real one.
        $id = strpos($route, 'organization') === 0
            ? $this->organizationInvitation('invitee@example.com')->id()->toString()
            : $this->f->invitation('invitee@example.com')->id()->toString();

        $this->actAs($this->f->person('outsider@example.com')->wordPressUserId());

        $this->assertSame(403, $this->call($route, $id)[0]);
    }

    public function test_the_invitee_screens_keep_answering_404_for_any_id_they_cannot_open(): void
    {
        $invitee = $this->f->person('invitee@example.com');
        $this->actAs($invitee->wordPressUserId());

        foreach (array_merge(self::MALFORMED_IDS, [OrganizationInvitationId::generate()->toString()]) as $id) {
            $this->assertSame(
                [404, 'stageart_organization_invitation_not_found'],
                self::answer($this->organizationRoutes->getMine(new WP_REST_Request(['id' => $id]))),
                "GET /me/organization-invitations/{$id}"
            );
        }

        foreach (array_merge(self::MALFORMED_IDS, [ParticipantInvitationId::generate()->toString()]) as $id) {
            $this->assertSame(
                [404, 'stageart_participant_invitation_not_found'],
                self::answer($this->participantRoutes->getMine(new WP_REST_Request(['id' => $id]))),
                "GET /me/participant-invitations/{$id}"
            );
        }

        // And the invitee still sees their own invitations.
        $this->assertSame(200, self::answer($this->organizationRoutes->getMine(new WP_REST_Request(['id' => $this->organizationInvitation('invitee@example.com')->id()->toString()])))[0]);
        $this->assertSame(200, self::answer($this->participantRoutes->getMine(new WP_REST_Request(['id' => $this->f->invitation('invitee@example.com')->id()->toString()])))[0]);
    }

    private function organizationInvitation(string $email): OrganizationInvitation
    {
        $invitation = OrganizationInvitation::create(
            $this->organization->id(),
            $email,
            '招待 花子',
            $this->f->primaryManager->id(),
            null,
            hash('sha256', random_bytes(16)),
            (new DateTimeImmutable())->add(new DateInterval('P1D'))
        );
        $this->organizationInvitations->save($invitation);

        return $invitation;
    }
}
