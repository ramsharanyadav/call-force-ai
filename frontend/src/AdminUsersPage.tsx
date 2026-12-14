import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import './AdminUsersPage.css'
import AppHeader from './AppHeader'

type StaffUser = { id: number; name: string; email: string; roles: string[]; permissions: string[]; direct_permissions: string[]; is_active: boolean }
type AuditEntry = { id: number; actor: { name: string; email: string } | null; action: string; method: string; route: string; subject_type: string | null; subject_id: number | null; status_code: number; ip_address: string | null; changed_fields: string[]; created_at: string | null }
type Options = { roles: string[]; permissions: string[]; role_permissions: Record<string, string[]> }
type Form = { name: string; email: string; password: string; password_confirmation: string; role: string; permissions: string[]; is_active: boolean }
const api = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'
const emptyForm: Form = { name: '', email: '', password: '', password_confirmation: '', role: '', permissions: [], is_active: true }

export default function AdminUsersPage({ token, permissions, onOrganizations, onAgents, onPackages, onFinance, onDashboard, onCampaigns, onSignOut }: { token: string; permissions: string[]; onOrganizations: () => void; onAgents: () => void; onPackages: () => void; onFinance: () => void; onDashboard: () => void; onCampaigns: () => void; onSignOut: () => void }) {
  const [users, setUsers] = useState<StaffUser[]>([])
  const [options, setOptions] = useState<Options>({ roles: [], permissions: [], role_permissions: {} })
  const [form, setForm] = useState<Form>(emptyForm)
  const [editing, setEditing] = useState<StaffUser | null>(null)
  const [showForm, setShowForm] = useState(false)
  const [currentPage, setCurrentPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [view, setView] = useState<'users' | 'audit'>('users')
  const [auditEntries, setAuditEntries] = useState<AuditEntry[]>([])
  const [auditPage, setAuditPage] = useState(1)
  const [auditLastPage, setAuditLastPage] = useState(1)

  const request = useCallback(async (path: string, init: RequestInit = {}) => {
    const response = await fetch(api + path, {
      ...init,
      headers: { Accept: 'application/json', Authorization: 'Bearer ' + token, ...(init.body ? { 'Content-Type': 'application/json' } : {}), ...init.headers },
    })
    const payload = response.status === 204 ? null : await response.json()
    if (!response.ok) throw new Error(payload?.message ?? 'Request failed')
    return payload
  }, [token])

  async function load(page = currentPage) {
    setError('')
    try {
      const [list, available] = await Promise.all([request('/admin-users?page=' + page), request('/admin-users/options')])
      setUsers(list.data)
      setCurrentPage(list.meta.current_page)
      setLastPage(list.meta.last_page)
      setOptions(available.data)
    } catch (e) { setError(e instanceof Error ? e.message : 'Could not load staff users') }
  }

  async function loadAudit(page = 1) {
    setError('')
    try {
      const result = await request('/audit-logs?page=' + page)
      setAuditEntries(result.data)
      setAuditPage(result.meta.current_page)
      setAuditLastPage(result.meta.last_page)
    } catch (e) { setError(e instanceof Error ? e.message : 'Could not load audit log') }
  }

  useEffect(() => {
    let active = true
    void Promise.all([request('/admin-users?page=1'), request('/admin-users/options')])
      .then(([list, available]) => {
        if (!active) return
        setUsers(list.data)
        setCurrentPage(list.meta.current_page)
        setLastPage(list.meta.last_page)
        setOptions(available.data)
      })
      .catch(e => {
        if (active) setError(e instanceof Error ? e.message : 'Could not load staff users')
      })
    return () => { active = false }
  }, [request])

  function beginCreate() {
    setEditing(null); setForm(emptyForm); setShowForm(true); setNotice(''); setError('')
  }

  function beginEdit(user: StaffUser) {
    setEditing(user)
    setForm({ name: user.name, email: user.email, password: '', password_confirmation: '', role: options.roles.includes(user.roles[0]) ? user.roles[0] : '', permissions: user.direct_permissions ?? [], is_active: user.is_active })
    setShowForm(true); setNotice(''); setError('')
  }

  async function save(event: FormEvent) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    const payload: Record<string, unknown> = { name: form.name, email: form.email, is_active: form.is_active, permissions: form.permissions }
    if (form.role) payload.role = form.role
    if (!editing || form.password) {
      payload.password = form.password
      payload.password_confirmation = form.password_confirmation
    }
    try {
      await request(editing ? '/admin-users/' + editing.id : '/admin-users', { method: editing ? 'PUT' : 'POST', body: JSON.stringify(payload) })
      setShowForm(false); setNotice(editing ? 'Staff user updated.' : 'Staff user created.')
      await load(currentPage)
    } catch (e) { setError(e instanceof Error ? e.message : 'Could not save staff user') }
    finally { setBusy(false) }
  }

  async function remove(user: StaffUser) {
    if (!window.confirm('Delete staff user ' + user.name + '?')) return
    setError(''); setNotice('')
    try { await request('/admin-users/' + user.id, { method: 'DELETE' }); setNotice('Staff user deleted.'); await load(currentPage) }
    catch (e) { setError(e instanceof Error ? e.message : 'Could not delete staff user') }
  }

  const inherited = new Set(options.role_permissions[form.role] ?? [])
  const canManage = permissions.includes('admins.manage')
  const canViewAudit = permissions.includes('audit.view')

  return <main className="staff-shell">
    <AppHeader current="Staff users" permissions={permissions} onDashboard={onDashboard} onCampaigns={onCampaigns} onOrganizations={onOrganizations} onAgents={onAgents} onPackages={onPackages} onFinance={onFinance} onAdmins={() => { }} onSignOut={onSignOut} />
    <section className="staff-content">
      <div className="staff-heading"><div><small>{view === 'audit' ? 'SECURITY' : 'ACCESS CONTROL'}</small><h1>{view === 'audit' ? 'Audit log' : 'Staff users'}</h1><p>{view === 'audit' ? 'Recent staff changes and administrative actions.' : 'Create Finance and Support accounts, then grant optional extra permissions.'}</p></div><div className="staff-heading-actions">{view === 'audit' ? <button onClick={() => setView('users')}>Back to staff users</button> : canViewAudit && <button onClick={() => { setView('audit'); void loadAudit(1) }}>Audit log</button>}{view === 'users' && canManage && <button className="staff-primary" onClick={beginCreate}>Add staff user</button>}</div></div>
      {notice && <div className="staff-notice">{notice}</div>}{error && <div className="staff-error">{error}</div>}

      {view === 'users' && showForm && <form className="staff-form" onSubmit={save}>
        <div className="staff-form-heading"><div><h2>{editing ? 'Edit staff user' : 'Create staff user'}</h2><p>Super Admin cannot be assigned to new users.</p></div><button type="button" className="staff-close" onClick={() => setShowForm(false)}>Close</button></div>
        <div className="staff-fields">
          <label>Name<input required maxLength={255} value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} /></label>
          <label>Email<input required type="email" value={form.email} onChange={e => setForm({ ...form, email: e.target.value })} /></label>
          <label>{editing ? 'New password (optional)' : 'Password'}<input required={!editing} type="password" minLength={12} autoComplete="new-password" value={form.password} onChange={e => setForm({ ...form, password: e.target.value })} /></label>
          <label>{editing ? 'Confirm new password' : 'Confirm password'}<input required={!editing || Boolean(form.password)} type="password" minLength={12} autoComplete="new-password" value={form.password_confirmation} onChange={e => setForm({ ...form, password_confirmation: e.target.value })} /></label>
          <label>Role<select required={!editing} value={form.role} onChange={e => setForm({ ...form, role: e.target.value })}><option value="">{editing ? 'Keep existing role' : 'Choose a role'}</option>{options.roles.map(role => <option key={role} value={role}>{role}</option>)}</select>{editing?.roles.includes('Super Admin') && <small className="staff-hint">This existing Super Admin role is retained unless you select Finance or Support.</small>}</label>
          <label className="staff-active"><input type="checkbox" checked={form.is_active} onChange={e => setForm({ ...form, is_active: e.target.checked })} /> Account active</label>
        </div>
        <fieldset className="staff-permissions"><legend>Permissions</legend><p>Role permissions are included automatically. Select any extra permissions to grant directly.</p><div className="staff-permission-grid">{options.permissions.map(permission => { const fromRole = inherited.has(permission); const checked = fromRole || form.permissions.includes(permission); return <label key={permission} className={fromRole ? 'inherited' : ''}><input type="checkbox" checked={checked} disabled={fromRole} onChange={e => setForm({ ...form, permissions: e.target.checked ? [...new Set([...form.permissions, permission])] : form.permissions.filter(item => item !== permission) })} /><span>{permission}</span>{fromRole && <small>from role</small>}</label> })}</div></fieldset>
        <div className="staff-form-actions"><button type="button" onClick={() => setShowForm(false)}>Cancel</button><button className="staff-primary" disabled={busy}>{busy ? 'Saving…' : editing ? 'Save changes' : 'Create user'}</button></div>
      </form>}

      {view === 'users' && <><div className="staff-table-wrap"><table className="staff-table"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Permissions</th><th>Status</th><th>Actions</th></tr></thead><tbody>{users.map(user => <tr key={user.id}><td>{user.name}</td><td>{user.email}</td><td>{user.roles.join(', ') || '—'}</td><td>{user.permissions.length} effective</td><td><span className={user.is_active ? 'staff-status active' : 'staff-status'}>{user.is_active ? 'Active' : 'Inactive'}</span></td><td className="staff-actions"><button onClick={() => beginEdit(user)}>Edit</button><button className="danger" onClick={() => void remove(user)}>Delete</button></td></tr>)}</tbody></table>{users.length === 0 && <div className="staff-empty">No staff users found.</div>}</div>
      <div className="staff-pagination"><span>Page {currentPage} of {lastPage}</span><button disabled={currentPage <= 1} onClick={() => void load(currentPage - 1)}>Previous</button><button disabled={currentPage >= lastPage} onClick={() => void load(currentPage + 1)}>Next</button></div></>}
      {view === 'audit' && <><div className="staff-table-wrap"><table className="staff-table audit-table"><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Target</th><th>Changed fields</th><th>Result</th><th>IP</th></tr></thead><tbody>{auditEntries.map(entry => <tr key={entry.id}><td>{entry.created_at ? new Date(entry.created_at).toLocaleString() : '—'}</td><td>{entry.actor ? <>{entry.actor.name}<small>{entry.actor.email}</small></> : 'Deleted user'}</td><td><code>{entry.method}</code> {entry.action.split('\\').pop()}</td><td>{entry.subject_type ? `${entry.subject_type} #${entry.subject_id ?? '—'}` : entry.route}</td><td>{entry.changed_fields.length ? entry.changed_fields.join(', ') : '—'}</td><td>{entry.status_code}</td><td>{entry.ip_address ?? '—'}</td></tr>)}</tbody></table>{auditEntries.length === 0 && <div className="staff-empty">No audit events recorded yet.</div>}</div>
      <div className="staff-pagination"><span>Page {auditPage} of {auditLastPage}</span><button disabled={auditPage <= 1} onClick={() => void loadAudit(auditPage - 1)}>Previous</button><button disabled={auditPage >= auditLastPage} onClick={() => void loadAudit(auditPage + 1)}>Next</button></div></>}
    </section>
  </main>
}
