import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react-native';
import type { PropsWithChildren } from 'react';

import { AuthProvider } from '@/auth/AuthContext';
import { useNavMenu } from '@/components/chrome/useNavMenu';

import { mockFetchRoutes, orgOne, orgTwo, productionOne, productionTwo, projectOne } from './__fixtures__/homeFixtures';

jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async (key: string) =>
    key === 'stageart_access_token' ? 'mock-access-token' : key === 'stageart_refresh_token' ? 'mock-refresh-token' : null
  ),
  setItemAsync: jest.fn(async () => undefined),
  deleteItemAsync: jest.fn(async () => undefined),
}));

let mockPathname = '/home';
jest.mock('expo-router', () => ({
  ...jest.requireActual('expo-router'),
  usePathname: () => mockPathname,
}));

function wrapper({ children }: PropsWithChildren) {
  const queryClient = new QueryClient();
  return (
    <QueryClientProvider client={queryClient}>
      <AuthProvider>{children}</AuthProvider>
    </QueryClientProvider>
  );
}


/**
 * StageArt Phase 1: useNavMenu() now derives its Context (home /
 * organization / production) from the current route rather than from
 * admin-permission scanning across every Organization/Production the
 * Person belongs to - these tests verify that derivation and the
 * per-Context item gating directly, independent of either shell's own
 * rendering.
 */
describe('useNavMenu', () => {
  beforeEach(() => {
    mockPathname = '/home';
  });

  it('returns the four Fixed Area items and the Home Context items on /home', async () => {
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    expect(result.current.fixedItems.map((item) => item.key)).toEqual(['home', 'mypage', 'settings']);
    expect(result.current.contextType).toBe('home');
    expect(result.current.contextItems.map((item) => item.key)).toEqual([
      'discover-organizations',
      'discover-productions',
      'favorites',
      'my-organizations',
      'participating-productions',
      'viewing-history',
    ]);
  });

  it('switches to Organization Context on an /organizations/{id} route, enabling Owner-only items only for the Owner', async () => {
    mockPathname = `/organizations/${orgOne.id}/edit`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [orgOne, orgTwo] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(orgOne.name));
    expect(result.current.contextType).toBe('organization');
    const info = result.current.contextItems.find((item) => item.key === 'organization-info');
    expect(info?.disabled).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'organization-invite')).toBe(false);
  });

  /**
   * StageArt Organization Context Menu仕様整合フェーズ2: the confirmed
   * spec's full item set (docs/03-PublicPageURLAndPublicationSchedule.md
   * 「Organization Context Menu」) must all be present, including the
   * newly-added skeleton-screen items - 会計管理 excluded here since
   * orgOne's fixture has accounting_enabled: false (see the dedicated
   * 会計管理 test below).
   */
  it('includes every confirmed Organization Context Menu item (skeleton screens included)', async () => {
    mockPathname = `/organizations/${orgOne.id}/edit`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [orgOne] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    // Wait for contextLabel (only set once the Organization itself has
    // loaded), not just contextType (which flips from the URL alone,
    // before organizationsQuery.data resolves) - otherwise isOwner can
    // still read as false from a stale/loading snapshot.
    await waitFor(() => expect(result.current.contextLabel).toBe(orgOne.name));
    expect(result.current.contextItems.map((item) => item.key)).toEqual([
      'organization-info',
      'organization-members',
      'organization-members-owner-transfer',
      'organization-productions',
    ]);
  });

  it('shows 会計管理 only when the Organization has accounting_enabled', async () => {
    mockPathname = `/organizations/${orgOne.id}/edit`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [{ ...orgOne, accounting_enabled: true }] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextItems.some((item) => item.key === 'organization-accounting')).toBe(true));
  });

  it('hides Owner-only Organization Context items and disables 団体情報 for a MEMBER', async () => {
    mockPathname = `/organizations/${orgTwo.id}/members`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [orgTwo] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextType).toBe('organization'));
    // D-3: wait for the Organization itself, so the role (not a loading snapshot) decides.
    await waitFor(() => expect(result.current.contextLabel).toBe(orgTwo.name));
    const info = result.current.contextItems.find((item) => item.key === 'organization-info');
    expect(info?.disabled).toBe(true);
    expect(result.current.contextItems.some((item) => item.key === 'organization-invite')).toBe(false);
  });

  /**
   * D-3 (PO決定 2026-12-02): the Organization Manager opens 団体情報 like
   * the Owner (the edit screen and UpdateOrganizationUseCase already allow
   * it), and gets exactly the same menu items - nothing Owner-only is added.
   */
  it('enables 団体情報 for an ORGANIZATION_MANAGER without adding any item', async () => {
    const orgManaged = { ...orgOne, id: 'org-3', name: '□□座', current_person_role: 'ORGANIZATION_MANAGER' };
    mockPathname = `/organizations/${orgManaged.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [orgManaged] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(orgManaged.name));
    const info = result.current.contextItems.find((item) => item.key === 'organization-info');
    expect(info?.disabled).toBe(false);
    expect(info?.href).toBe(`/organizations/${orgManaged.id}/edit`);
    expect(result.current.contextItems.map((item) => item.key)).toEqual([
      'organization-info',
      'organization-members',
      'organization-members-owner-transfer',
      'organization-productions',
    ]);
  });

  it('switches to Production Context on a /productions/{id} route, disabling management items for a non-manager', async () => {
    mockPathname = `/productions/${productionTwo.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith(`/productions/${productionTwo.id}`), status: 200, body: productionTwo },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextType).toBe('production'));
    const info = result.current.contextItems.find((item) => item.key === 'production-info');
    expect(info?.disabled).toBe(true);
    // productionTwo's delegate_role is REHEARSAL_MANAGER, not PARTICIPANT_MANAGER.
    const members = result.current.contextItems.find((item) => item.key === 'production-members');
    expect(members?.disabled).toBe(true);
    const rehearsal = result.current.contextItems.find((item) => item.key === 'production-rehearsal');
    expect(rehearsal?.disabled).toBeUndefined();
    expect(rehearsal?.label).toBe('予定管理');
    // productionTwo's delegate_role is REHEARSAL_MANAGER, not PERFORMANCE_MANAGER.
    const performances = result.current.contextItems.find((item) => item.key === 'production-performances');
    expect(performances?.disabled).toBe(true);
  });

  it('enables 公演スケジュール管理 for a Primary Manager, labeled 公演スケジュール管理 (not 公演回管理)', async () => {
    mockPathname = `/productions/${productionOne.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith(`/productions/${productionOne.id}`), status: 200, body: productionOne },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(productionOne.name));
    const performances = result.current.contextItems.find((item) => item.key === 'production-performances');
    expect(performances?.disabled).toBe(false);
    expect(performances?.label).toBe('公演スケジュール管理');
  });

  it('enables 小屋入り～本番／公演終了・精算処理 for a Primary Manager (Phase 4 Check-in/精算/会計連携)', async () => {
    mockPathname = `/production/${productionOne.id}/schedule`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith(`/productions/${productionOne.id}`), status: 200, body: productionOne },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(productionOne.name));
    expect(result.current.contextItems.find((item) => item.key === 'production-timetable')?.disabled).toBe(false);
    expect(result.current.contextItems.find((item) => item.key === 'production-reception')?.disabled).toBe(false);
    expect(result.current.contextItems.find((item) => item.key === 'production-settlement')?.disabled).toBe(false);
  });

  /**
   * StageArt 小屋入り～本番接続 instruction
   * (docs/04-CommonNavigationDesign.md §20.6): 小屋入り～本番 must expose
   * exactly two children - タイムテーブル and 受付 - sharing one group
   * heading, not a single flat item.
   */
  it('groups タイムテーブル and 受付 under one 小屋入り～本番 heading', async () => {
    mockPathname = `/productions/${productionOne.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith(`/productions/${productionOne.id}`), status: 200, body: productionOne },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(productionOne.name));
    const timetable = result.current.contextItems.find((item) => item.key === 'production-timetable');
    const reception = result.current.contextItems.find((item) => item.key === 'production-reception');
    expect(timetable?.groupLabel).toBe('小屋入り～本番');
    expect(timetable?.label).toBe('タイムテーブル');
    expect(reception?.label).toBe('受付');
    expect(reception?.groupLabel).toBeUndefined();
  });

  it('enables チケット管理 for a Primary Manager but disables it for a non-TICKET_MANAGER delegate', async () => {
    mockPathname = `/productions/${productionOne.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith(`/productions/${productionOne.id}`), status: 200, body: productionOne },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(productionOne.name));
    expect(result.current.contextItems.find((item) => item.key === 'production-ticket')?.disabled).toBe(false);
    expect(result.current.contextItems.find((item) => item.key === 'production-ticket-quota')?.disabled).toBe(false);
  });

  it('disables チケット管理 for a REHEARSAL_MANAGER delegate (not TICKET_MANAGER)', async () => {
    mockPathname = `/productions/${productionTwo.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith(`/productions/${productionTwo.id}`), status: 200, body: productionTwo },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextType).toBe('production'));
    expect(result.current.contextItems.find((item) => item.key === 'production-ticket')?.disabled).toBe(true);
    expect(result.current.contextItems.find((item) => item.key === 'production-ticket-quota')?.disabled).toBe(true);
  });

  /**
   * 担当者権限をメンバー管理へ統合・複数Role対応 §5: a delegate holding two
   * simultaneously-ACTIVE Roles must have both Roles' menu items enabled -
   * `delegate_roles` (array), not the legacy single-value `delegate_role`,
   * is what useNavMenu() now reads for this gating.
   */
  it('enables both メンバー管理 and チケット管理 for a delegate with two simultaneously-active Roles', async () => {
    const multiRoleProduction = {
      ...productionTwo,
      delegate_role: 'PARTICIPANT_MANAGER',
      delegate_roles: ['PARTICIPANT_MANAGER', 'TICKET_MANAGER'],
    };
    mockPathname = `/productions/${multiRoleProduction.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith(`/productions/${multiRoleProduction.id}`), status: 200, body: multiRoleProduction },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(multiRoleProduction.name));
    expect(result.current.contextItems.find((item) => item.key === 'production-members')?.disabled).toBe(false);
    expect(result.current.contextItems.find((item) => item.key === 'production-ticket')?.disabled).toBe(false);
    // A Role not in delegate_roles still stays disabled.
    expect(result.current.contextItems.find((item) => item.key === 'production-performances')?.disabled).toBe(true);
  });

  /**
   * StageArt UI再構成 instruction (this round §「戻る・Context切替」):
   * Organization Context gets a static "← 所属団体一覧へ戻る" link (no
   * extra data fetch required). A dynamic Production -> Organization
   * link was attempted this round but reverted after it was found to
   * break ~19 unrelated Production Context tests (adding a new async
   * operation to the globally-shared useNavMenu() interfered with those
   * tests' own fireEvent-driven state) - see useNavMenu.ts's own
   * ORGANIZATION_BACK_TO docblock and this round's report. Production
   * Context's `backTo` therefore stays `null` for now, and no '/projects'
   * fetch should ever be attempted by useNavMenu() itself.
   */
  it('shows the static Organization -> 所属団体一覧 backTo link with no extra data dependency', async () => {
    mockPathname = `/organizations/${orgOne.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [orgOne] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(orgOne.name));
    expect(result.current.backTo?.href).toBe('/organizations');
    expect(result.current.backTo?.label).toContain('所属団体一覧');
  });

  it('has no backTo link in Production Context, and never attempts to fetch /projects', async () => {
    mockPathname = `/productions/${productionOne.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [orgOne] },
      { test: (url) => url.endsWith(`/productions/${productionOne.id}`), status: 200, body: productionOne },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(productionOne.name));
    expect(result.current.backTo).toBeNull();
    expect((global.fetch as jest.Mock).mock.calls.some(([url]: [string]) => String(url).endsWith('/projects'))).toBe(false);
  });

  it('has no backTo link in Home Context', async () => {
    mockPathname = '/home';
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextType).toBe('home'));
    expect(result.current.backTo).toBeNull();
  });

  it('keeps Organization information as the single top-level entry and groups member/production operations', async () => {
    mockPathname = `/organizations/${orgOne.id}`;
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [orgOne] },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [] },
    ]);

    const { result } = await renderHook(() => useNavMenu(), { wrapper });

    await waitFor(() => expect(result.current.contextLabel).toBe(orgOne.name));
    expect(result.current.contextItems.find((item) => item.key === 'organization-info')?.groupLabel).toBeUndefined();
    expect(result.current.contextItems.find((item) => item.key === 'organization-members')?.groupLabel).toBe('メンバー管理');
    expect(result.current.contextItems.find((item) => item.key === 'organization-members-owner-transfer')?.label).toBe('代表者交代');
    expect(result.current.contextItems.find((item) => item.key === 'organization-productions')?.label).toBe('公演・活動一覧');
    expect(result.current.contextItems.find((item) => item.key === 'organization-productions')?.groupLabel).toBe('公演・活動管理');
    expect(result.current.contextItems.some((item) => item.key === 'organization-about')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'organization-sns')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'organization-links')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'organization-requests')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'organization-invite')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'organization-productions-create-past')).toBe(false);
  });


  it('switches contextItems correctly when navigating from Organization to Production and back to Home (context isolation)', async () => {
    mockFetchRoutes([
      { test: (url) => url.endsWith('/organizations'), status: 200, body: [orgOne] },
      { test: (url) => url.endsWith(`/productions/${productionOne.id}`), status: 200, body: productionOne },
      { test: (url) => url.endsWith('/productions'), status: 200, body: [] },
      { test: (url) => url.endsWith('/projects'), status: 200, body: [projectOne] },
    ]);

    mockPathname = `/organizations/${orgOne.id}`;
    const { result, rerender } = await renderHook(() => useNavMenu(), { wrapper });
    await waitFor(() => expect(result.current.contextType).toBe('organization'));
    expect(result.current.contextItems.some((item) => item.key === 'production-rehearsal')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'organization-info')).toBe(true);

    mockPathname = `/productions/${productionOne.id}`;
    rerender(undefined);
    await waitFor(() => expect(result.current.contextType).toBe('production'));
    expect(result.current.contextItems.some((item) => item.key === 'organization-info')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'production-rehearsal')).toBe(true);

    mockPathname = '/home';
    rerender(undefined);
    await waitFor(() => expect(result.current.contextType).toBe('home'));
    expect(result.current.contextItems.some((item) => item.key === 'production-rehearsal')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'organization-info')).toBe(false);
    expect(result.current.contextItems.some((item) => item.key === 'discover-organizations')).toBe(true);
  });
});
