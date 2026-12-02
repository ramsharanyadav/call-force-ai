import './AppHeader.css'

type Props = {
  current: string
  permissions: string[]
  onDashboard?: () => void
  onCampaigns?: () => void
  onOrganizations?: () => void
  onAgents?: () => void
  onPackages?: () => void
  onFinance?: () => void
  onAdmins?: () => void
  onSignOut: () => void
}

export default function AppHeader({ current, permissions, onDashboard, onCampaigns, onOrganizations, onAgents, onPackages, onFinance, onAdmins, onSignOut }: Props) {
  const item = (label: string, permission: string, action?: () => void) => {
    if (!permissions.includes(permission)) return null
    return current === label || !action
      ? <span className="app-nav-current" aria-current="page" key={label}>{label}</span>
      : <button key={label} onClick={action}>{label}</button>
  }

  return <header className="app-topbar">
    <strong className="app-brand">CALL FORCE <i>AI</i></strong>
    <nav className="app-nav" aria-label="Main navigation">
      {item('Dashboard', 'dashboard.view', onDashboard)}
      {item('Campaigns', 'campaigns.manage', onCampaigns)}
      {item('Organizations', 'organizations.view', onOrganizations)}
      {item('Agents', 'agents.view', onAgents)}
      {item('Packages & payments', 'packages.manage', onPackages)}
      {item('Finance', 'finance.view', onFinance)}
      {item('Staff users', 'admins.manage', onAdmins)}
      <button className="app-signout" onClick={onSignOut}>Sign out</button>
    </nav>
  </header>
}
