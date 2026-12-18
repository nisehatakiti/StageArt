import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import { Text } from 'react-native';

import { AuthProvider } from '@/auth/AuthContext';
import { WebSidebarNav } from '@/components/chrome/WebSidebarNav';
import { OrganizationProvider } from '@/features/organization/OrganizationContext';

import { mockFetchRoutes, orgOne, orgTwo } from './__fixtures__/homeFixtures';
import OrganizationEditScreen from '../app/(app)/organizations/[id]/edit';

jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async (key: string) =>
    key === 'stageart_access_token' ? 'mock-access-token' : key === 'stageart_refresh_token' ? 'mock-refresh-token' : null
  ),
  setItemAsync: jest.fn(async () => undefined),
  deleteItemAsync: jest.fn(async () => undefined),
}));

const mockPush = jest.fn();
let mockPathname = '/home';
let mockOrganizationId = 'org-3';
jest.mock('expo-router', () => ({
  ...jest.requireActual('expo-router'),
  usePathname: () => mockPathname,
  useRouter: () => ({ push: mockPush, replace: jest.fn(), back: jest.fn() }),
  useLocalSearchParams: () => ({ id: mockOrganizationId }),
}));

/** An Organization in which the signed-in Person is the Organization Manager (団体代理人). */
const orgManaged = { ...orgOne, id: 'org-3', name: '□□座', current_person_role: 'ORGANIZATION_MANAGER' };

function renderWithProviders(node: React.ReactNode) {
  const queryClient = new QueryClient();
  return render(
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <OrganizationProvider>{node}</OrganizationProvider>
      </AuthProvider>
    </QueryClientProvider>
  );
}

function mockOrganizations() {
  mockFetchRoutes([
    { test: (u) => u.endsWith('/organizations'), status: 200, body: [orgOne, orgTwo, orgManaged] },
    { test: (u) => u.endsWith('/organizations/org-3'), status: 200, body: orgManaged },
    { test: (u) => u.endsWith('/organizations/org-3/sns'), status: 200, body: [] },
    { test: (u) => u.endsWith('/organizations/org-3/external-links'), status: 200, body: [] },
    { test: (u) => u.endsWith('/productions'), status: 200, body: [] },
    { test: (u) => u.endsWith('/projects'), status: 200, body: [] },
  ]);
}

/**
 * D-3 (PO決定 2026-12-02): an Organization Manager reaches 団体情報 from
 * the Organization menu and can edit what the server already lets them
 * edit (UpdateOrganizationUseCase + logo / SNS / external links). Owner-
 * only operations are not widened: the menu gains no new item, and a
 * plain Member still cannot open 団体情報.
 */
describe('D-3: 団体情報 for the Organization Manager', () => {
  beforeEach(() => {
    mockPush.mockClear();
    mockPathname = '/home';
    mockOrganizationId = 'org-3';
  });

  it('lets the Organization Manager open 団体情報 from the sidebar', async () => {
    mockPathname = '/organizations/org-3';
    mockOrganizations();

    renderWithProviders(
      <WebSidebarNav>
        <Text>content</Text>
      </WebSidebarNav>
    );

    await waitFor(() => expect(screen.getByTestId('web-chrome-context-label')).toHaveTextContent('□□座'));
    fireEvent.press(screen.getByTestId('web-chrome-nav-organization-info'));

    expect(mockPush).toHaveBeenCalledWith('/organizations/org-3/edit');
  });

  it('keeps 団体情報 closed to a plain Member', async () => {
    mockPathname = '/organizations/org-2';
    mockOrganizations();

    renderWithProviders(
      <WebSidebarNav>
        <Text>content</Text>
      </WebSidebarNav>
    );

    await waitFor(() => expect(screen.getByTestId('web-chrome-context-label')).toHaveTextContent(orgTwo.name));
    fireEvent.press(screen.getByTestId('web-chrome-nav-organization-info'));

    expect(mockPush).not.toHaveBeenCalled();
  });

  it('shows the Organization Manager the edit form with the logo, SNS and external-link sections', async () => {
    mockOrganizations();

    renderWithProviders(<OrganizationEditScreen />);

    await waitFor(() => expect(screen.getByTestId('organization-edit-name')).toBeVisible());
    expect(screen.queryByTestId('organization-edit-forbidden')).toBeNull();
    expect(screen.getByTestId('organization-edit-slug')).toBeVisible();
    expect(screen.getByTestId('organization-edit-description')).toBeVisible();
    expect(screen.getByTestId('organization-edit-published')).toBeVisible();
    expect(screen.getByTestId('organization-edit-submit')).toBeVisible();
    expect(screen.getByTestId('organization-edit-logo-change')).toBeVisible();
    await waitFor(() => expect(screen.getByTestId('organization-edit-sns-section')).toBeVisible());
    expect(screen.getByTestId('organization-edit-external-links-section')).toBeVisible();
  });

  it('still refuses the edit form to a plain Member', async () => {
    mockOrganizationId = 'org-2';
    mockOrganizations();

    renderWithProviders(<OrganizationEditScreen />);

    await waitFor(() => expect(screen.getByTestId('organization-edit-forbidden')).toBeVisible());
    expect(screen.queryByTestId('organization-edit-name')).toBeNull();
  });
});
