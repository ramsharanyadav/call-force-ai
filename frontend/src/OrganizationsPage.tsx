import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import './OrganizationsPage.css'

type Transaction = { id: number; type: string; amount_paise: number; balance_after_paise: number; description: string | null; created_at: string }
type Agent = { id: number; name: string; status: string }
type Org = {
  id: number; name: string; contact_email: string | null; contact_phone: string | null; status: 'active' | 'inactive'
  sms_enabled: boolean; call_transfer_enabled: boolean; caller_memory_enabled: boolean; agents_count?: number
  created_at: string; wallet?: { balance_paise: number; currency: string; transactions?: Transaction[] } | null; agents?: Agent[]
}
type Filters = { search: string; status: string; created_from: string; created_to: string; sms_enabled: string; call_transfer_enabled: string; caller_memory_enabled: string }
type FormData = { name: string; contact_email: string; contact_phone: string; status: 'active' | 'inactive'; sms_enabled: boolean; call_transfer_enabled: boolean; caller_memory_enabled: boolean }
const blankFilters: Filters = { search: '', status: '', created_from: '', created_to: '', sms_enabled: '', call_transfer_enabled: '', caller_memory_enabled: '' }
const blankForm: FormData = { name: '', contact_email: '', contact_phone: '', status: 'active', sms_enabled: false, call_transfer_enabled: false, caller_memory_enabled: false }
const api = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

export default function OrganizationsPage({ token, permissions, onSignOut, onAgents, onPackages, onFinance, onDashboard, onCampaigns, onAdmins }: { token: string; permissions: string[]; onSignOut: () => void; onAgents: () => void; onPackages: () => void; onFinance: () => void; onDashboard: () => void; onCampaigns: () => void; onAdmins: () => void }) {
  const [rows, setRows] = useState<Org[]>([])
  const [filters, setFilters] = useState(blankFilters)
  const [draft, setDraft] = useState(blankFilters)
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [selected, setSelected] = useState<number[]>([])
  const [editing, setEditing] = useState<Org | null | false>(false)
  const [form, setForm] = useState<FormData>(blankForm)
  const [detail, setDetail] = useState<Org | null>(null)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const canManage = permissions.includes('organizations.manage')
  const canExport = permissions.includes('organizations.export')

  async function request(path: string, options: RequestInit = {}) {
    const response = await fetch(api + path, {
      ...options,
      headers: { Accept: 'application/json', Authorization: 'Bearer ' + token, ...(options.body ? { 'Content-Type': 'application/json' } : {}), ...options.headers },
    })
    const payload = response.status === 204 ? null : await response.json()
    if (!response.ok) throw new Error(payload?.message ?? 'Request failed')
    return payload
  }

  async function load(targetPage = page, applied = filters) {
    setError('')
    const params = new URLSearchParams({ page: String(targetPage), per_page: '20' })
    Object.entries(applied).forEach(([key, value]) => { if (value !== '') params.set(key, value) })
    try {
      const payload = await request('/organizations?' + params.toString())
      setRows(payload.data)
      setPage(payload.meta.current_page)
      setLastPage(payload.meta.last_page)
      setSelected([])
    } catch (e) { setError(e instanceof Error ? e.message : 'Could not load organizations') }
  }

  useEffect(() => { void load(1, blankFilters) }, [])

  function edit(org?: Org) {
    setEditing(org ?? null)
    setForm(org ? {
      name: org.name, contact_email: org.contact_email ?? '', contact_phone: org.contact_phone ?? '',
      status: org.status, sms_enabled: org.sms_enabled, call_transfer_enabled: org.call_transfer_enabled,
      caller_memory_enabled: org.caller_memory_enabled,
    } : blankForm)
  }

  async function save(event: FormEvent) {
    event.preventDefault()
    try {
      await request(editing ? '/organizations/' + editing.id : '/organizations', {
        method: editing ? 'PUT' : 'POST', body: JSON.stringify({ ...form, contact_email: form.contact_email || null, contact_phone: form.contact_phone || null }),
      })
      setEditing(false); setNotice(editing ? 'Organization updated.' : 'Organization created.')
      await load(page)
    } catch (e) { setError(e instanceof Error ? e.message : 'Could not save organization') }
  }

  async function setStatus(org: Org) {
    try {
      await request('/organizations/' + org.id + '/status', { method: 'PATCH', body: JSON.stringify({ status: org.status === 'active' ? 'inactive' : 'active' }) })
      setNotice('Organization status updated.'); await load(page)
    } catch (e) { setError(e instanceof Error ? e.message : 'Could not update status') }
  }

  async function remove(org: Org) {
    if (!window.confirm('Delete ' + org.name + '?')) return
    try { await request('/organizations/' + org.id, { method: 'DELETE' }); setNotice('Organization deleted.'); await load(page) }
    catch (e) { setError(e instanceof Error ? e.message : 'Could not delete organization') }
  }

  async function bulk(action: 'activate' | 'deactivate' | 'delete') {
    if (!selected.length) return
    if (action === 'delete' && !window.confirm('Delete ' + selected.length + ' organizations?')) return
    try {
      const result = await request('/organizations/bulk', { method: 'POST', body: JSON.stringify({ ids: selected, action }) })
      setNotice(result.affected + ' organizations updated.'); await load(page)
    } catch (e) { setError(e instanceof Error ? e.message : 'Bulk action failed') }
  }

  async function showDetail(org: Org) {
    try { const result = await request('/organizations/' + org.id); setDetail(result.data) }
    catch (e) { setError(e instanceof Error ? e.message : 'Could not load details') }
  }

  async function exportCsv() {
    try {
      const params = new URLSearchParams(Object.entries(filters).filter(([, value]) => value !== '') as [string, string][])
      const response = await fetch(api + '/organizations/export?' + params, { headers: { Accept: 'text/csv', Authorization: 'Bearer ' + token } })
      if (!response.ok) throw new Error('Could not export organizations')
      const url = URL.createObjectURL(await response.blob())
      const anchor = document.createElement('a'); anchor.href = url; anchor.download = 'organizations.csv'; anchor.click(); URL.revokeObjectURL(url)
    } catch (e) { setError(e instanceof Error ? e.message : 'Export failed') }
  }

  const toggle = (id: number) => setSelected(values => values.includes(id) ? values.filter(value => value !== id) : [...values, id])
  const rupees = (paise: number) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(paise / 100)

  return <main className="org-shell">
    <header className="org-top"><strong>CALL FORCE <i>AI</i></strong><div>{permissions.includes('dashboard.view')&&<button onClick={onDashboard}>Dashboard</button>}{permissions.includes('campaigns.manage')&&<button onClick={onCampaigns}>Campaigns</button>}<button onClick={onAgents}>Agents</button>{permissions.includes('packages.manage')&&<button onClick={onPackages}>Packages & payments</button>}{permissions.includes('finance.view')&&<button onClick={onFinance}>Finance</button>}{permissions.includes('admins.manage')&&<button onClick={onAdmins}>Staff users</button>}<span>Organizations</span><button onClick={onSignOut}>Sign out</button></div></header>
    <section className="org-content">
      <div className="org-heading"><div><small>PLATFORM MANAGEMENT</small><h1>Organizations</h1><p>Manage accounts, platform features, and wallet activity.</p></div>
        <div className="org-tools">{canExport && <button className="secondary" onClick={exportCsv}>Export CSV</button>}{canManage && <button className="primary" onClick={() => edit()}>Add organization</button>}</div>
      </div>
      {notice && <p className="org-notice">{notice}<button onClick={() => setNotice('')}>Dismiss</button></p>}
      {error && <p className="org-error" role="alert">{error}</p>}
      <form className="org-filters" onSubmit={e => { e.preventDefault(); setFilters(draft); void load(1, draft) }}>
        <input aria-label="Search" placeholder="Search name, email, or phone" value={draft.search} onChange={e => setDraft({ ...draft, search: e.target.value })} />
        <select aria-label="Status" value={draft.status} onChange={e => setDraft({ ...draft, status: e.target.value })}><option value="">Any status</option><option value="active">Active</option><option value="inactive">Inactive</option></select>
        <label>From<input type="date" value={draft.created_from} onChange={e => setDraft({ ...draft, created_from: e.target.value })} /></label>
        <label>To<input type="date" value={draft.created_to} onChange={e => setDraft({ ...draft, created_to: e.target.value })} /></label>
        {(['sms_enabled', 'call_transfer_enabled', 'caller_memory_enabled'] as const).map((key, i) => <select key={key} aria-label={['SMS', 'Call transfer', 'Caller memory'][i]} value={draft[key]} onChange={e => setDraft({ ...draft, [key]: e.target.value })}><option value="">Any {['SMS', 'call transfer', 'caller memory'][i]}</option><option value="1">Enabled</option><option value="0">Disabled</option></select>)}
        <button className="secondary">Apply filters</button>
      </form>
      {canManage && selected.length > 0 && <div className="org-bulk"><b>{selected.length} selected</b><button onClick={() => void bulk('activate')}>Activate</button><button onClick={() => void bulk('deactivate')}>Deactivate</button><button className="danger" onClick={() => void bulk('delete')}>Delete</button></div>}
      <div className="org-table-wrap"><table className="org-table"><thead><tr><th><input type="checkbox" aria-label="Select current page" checked={rows.length > 0 && rows.every(row => selected.includes(row.id))} onChange={e => setSelected(e.target.checked ? rows.map(row => row.id) : [])} /></th><th>Organization</th><th>Status</th><th>Features</th><th>Agents</th><th>Wallet</th><th>Created</th><th>Actions</th></tr></thead>
        <tbody>{rows.map(org => <tr key={org.id}><td><input type="checkbox" aria-label={'Select ' + org.name} checked={selected.includes(org.id)} onChange={() => toggle(org.id)} /></td><td><b>{org.name}</b><small>{org.contact_email || org.contact_phone || 'No contact details'}</small></td><td><span className={'org-status ' + org.status}>{org.status}</span></td>
          <td>{[org.sms_enabled && 'SMS', org.call_transfer_enabled && 'Transfer', org.caller_memory_enabled && 'Memory'].filter(Boolean).join(', ') || 'None'}</td><td>{org.agents_count ?? 0}</td><td>{rupees(org.wallet?.balance_paise ?? 0)}</td><td>{new Date(org.created_at).toLocaleDateString()}</td>
          <td className="org-actions"><button onClick={() => void showDetail(org)}>Details</button>{canManage && <><button onClick={() => edit(org)}>Edit</button><button onClick={() => void setStatus(org)}>{org.status === 'active' ? 'Deactivate' : 'Activate'}</button><button className="danger" onClick={() => void remove(org)}>Delete</button></>}</td>
        </tr>)}</tbody>
      </table>{rows.length === 0 && <p className="org-empty">No organizations match these filters.</p>}</div>
      <footer className="org-pagination"><span>Page {page} of {lastPage}</span><div><button disabled={page <= 1} onClick={() => void load(page - 1)}>Previous</button><button disabled={page >= lastPage} onClick={() => void load(page + 1)}>Next</button></div></footer>
    </section>
    {editing !== false && <div className="org-overlay"><form className="org-modal" onSubmit={save}><button type="button" className="close" onClick={() => setEditing(false)}>×</button><small>ORGANIZATION DETAILS</small><h2>{editing ? 'Edit organization' : 'Add organization'}</h2>
      <label>Name<input required minLength={2} value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} /></label>
      <label>Contact email<input type="email" value={form.contact_email} onChange={e => setForm({ ...form, contact_email: e.target.value })} /></label>
      <label>Contact phone<input value={form.contact_phone} onChange={e => setForm({ ...form, contact_phone: e.target.value })} /></label>
      <label>Status<select value={form.status} onChange={e => setForm({ ...form, status: e.target.value as FormData['status'] })}><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
      <fieldset><legend>Features</legend>{(['sms_enabled', 'call_transfer_enabled', 'caller_memory_enabled'] as const).map((key, i) => <label className="org-check" key={key}><input type="checkbox" checked={form[key]} onChange={e => setForm({ ...form, [key]: e.target.checked })} />{['SMS', 'Call transfer', 'Caller memory'][i]}</label>)}</fieldset>
      <div className="org-modal-actions"><button type="button" className="secondary" onClick={() => setEditing(false)}>Cancel</button><button className="primary">{editing ? 'Save changes' : 'Create organization'}</button></div>
    </form></div>}
    {detail && <div className="org-overlay" onClick={() => setDetail(null)}><section className="org-modal org-detail" onClick={e => e.stopPropagation()}><button className="close" onClick={() => setDetail(null)}>×</button><small>ORGANIZATION</small><h2>{detail.name}</h2><p>{detail.contact_email || 'No email'} · {detail.status}</p><div className="detail-wallet"><span>Wallet balance</span><b>{rupees(detail.wallet?.balance_paise ?? 0)}</b></div><h3>Agents ({detail.agents?.length ?? 0})</h3>{detail.agents?.length ? detail.agents.map(a => <p key={a.id}>{a.name} <span>{a.status}</span></p>) : <p>No agents yet.</p>}<h3>Recent wallet transactions</h3>{detail.wallet?.transactions?.length ? detail.wallet.transactions.map(t => <p className="detail-transaction" key={t.id}><span>{t.description || t.type}</span><b>{t.type} {rupees(t.amount_paise)}</b></p>) : <p>No transactions yet.</p>}</section></div>}
  </main>
}
