import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import './CampaignsPage.css'

type Org = { id: number; name: string }
type Agent = { id: number; organization_id: number; name: string; direction: string; status: string }
type Campaign = { id: number; organization_id: number; agent_id: number; outbound_number: string|null; organization?: Org; agent?: { id: number; name: string }; name: string; status: string; contacts_count: number; pending_count: number; dialing_count: number; in_progress_count: number; ended_count: number; declined_count: number; unanswered_count: number; failed_count: number; cancelled_count: number; created_at: string }
type Contact = { id: number; name: string|null; phone_e164: string; context: string|null; custom_fields: Record<string,string>; status: string; attempts: number; duration_seconds: number; last_error: string|null }
type Progress = { status: string; total: number; finished: number; progress_percent: number; contacts: Record<string,number>; duration_seconds: number; cost_paise: number; revenue_paise: number }
type Filters = { organization_id: string; status: string; created_from: string; created_to: string }
const blank: Filters = { organization_id: '', status: '', created_from: '', created_to: '' }
const api = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

export default function CampaignsPage({ token, permissions, onOrganizations, onAgents, onPackages, onFinance, onDashboard, onAdmins, onSignOut }: { token: string; permissions: string[]; onOrganizations: () => void; onAgents: () => void; onPackages: () => void; onFinance: () => void; onDashboard: () => void; onAdmins: () => void; onSignOut: () => void }) {
  const [organizations, setOrganizations] = useState<Org[]>([])
  const [agents, setAgents] = useState<Agent[]>([])
  const [campaigns, setCampaigns] = useState<Campaign[]>([])
  const [selectedId, setSelectedId] = useState<number|null>(null)
  const [contacts, setContacts] = useState<Contact[]>([])
  const [progress, setProgress] = useState<Progress|null>(null)
  const [filters, setFilters] = useState(blank)
  const [draft, setDraft] = useState(blank)
  const [form, setForm] = useState({ name: '', organization_id: '', agent_id: '', outbound_number: '' })
  const [file, setFile] = useState<File|null>(null)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const selected = campaigns.find(campaign => campaign.id === selectedId) ?? null

  async function request(path: string, options: RequestInit = {}) {
    const headers = new Headers(options.headers)
    headers.set('Accept', 'application/json')
    headers.set('Authorization', 'Bearer ' + token)
    if (options.body && !(options.body instanceof FormData)) headers.set('Content-Type', 'application/json')
    const response = await fetch(api + path, { ...options, headers })
    const payload = await response.json()
    if (!response.ok) throw new Error(payload?.message ?? 'Request failed')
    return payload
  }

  async function loadCampaigns(applied = filters) {
    const query = new URLSearchParams({ per_page: '50' })
    Object.entries(applied).forEach(([key, value]) => { if (value) query.set(key, value) })
    const result = await request('/campaigns?' + query)
    setCampaigns(result.data)
  }

  async function loadDetail(id: number) {
    setSelectedId(id)
    try {
      const [status, rows] = await Promise.all([request(`/campaigns/${id}/report`), request(`/campaigns/${id}/contacts?per_page=100` )])
      setProgress(status.data)
      setContacts(rows.data)
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Could not load campaign report') }
  }

  useEffect(() => {
    void Promise.all([request('/organizations?per_page=100'), request('/agents?per_page=100')])
      .then(([orgs, agentRows]) => { setOrganizations(orgs.data); setAgents(agentRows.data) })
      .catch(reason => setError(reason instanceof Error ? reason.message : 'Could not load organizations and agents'))
    void loadCampaigns(blank).catch(reason => setError(reason instanceof Error ? reason.message : 'Could not load campaigns'))
  }, [])

  useEffect(() => {
    if (!selectedId) return
    const timer = window.setInterval(() => {
      void Promise.all([request(`/campaigns/${selectedId}/progress`), request(`/campaigns/${selectedId}/contacts?per_page=100`)]).then(([result, rows]) => {
        setProgress(result.data)
        setContacts(rows.data)
        setCampaigns(rows => rows.map(row => row.id === selectedId ? { ...row, status: result.data.status } : row))
      }).catch(() => {})
    }, 2500)
    return () => window.clearInterval(timer)
  }, [selectedId])

  async function upload(event: FormEvent) {
    event.preventDefault()
    if (!file) { setError('Select a CSV or XLSX file.'); return }
    setError('')
    const body = new FormData()
    body.set('name', form.name)
    body.set('organization_id', form.organization_id)
    body.set('agent_id', form.agent_id)
    body.set('outbound_number', form.outbound_number)
    body.set('file', file)
    try {
      const result = await request('/campaigns', { method: 'POST', body })
      setNotice(`Campaign created: ${result.import.accepted} contacts accepted, ${result.import.invalid} invalid, ${result.import.duplicates} duplicate, ${result.import.blocked_active_campaign} active-campaign conflicts skipped.`)
      setForm({ name: '', organization_id: '', agent_id: '', outbound_number: '' }); setFile(null)
      await loadCampaigns()
      await loadDetail(result.data.id)
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Could not create campaign') }
  }

  async function control(action: 'start'|'pause'|'resume'|'stop', campaign: Campaign) {
    setError('')
    try {
      await request(`/campaigns/${campaign.id}/${action}`, { method: 'POST' })
      setNotice(`Campaign ${({start:'started',pause:'paused',resume:'resumed',stop:'stopped'} as const)[action]}.`)
      await loadCampaigns()
      await loadDetail(campaign.id)
    } catch (reason) { setError(reason instanceof Error ? reason.message : `Could not ${action} campaign`) }
  }

  async function exportReport(campaign: Campaign) {
    setError('')
    try {
      const response = await fetch(api + `/campaigns/${campaign.id}/report/export`, { headers: { Accept: 'text/csv', Authorization: 'Bearer ' + token } })
      if (!response.ok) throw new Error('Could not export campaign report')
      const url = URL.createObjectURL(await response.blob())
      const anchor = document.createElement('a'); anchor.href = url; anchor.download = `campaign-${campaign.id}-report.csv`; anchor.click(); URL.revokeObjectURL(url)
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Could not export campaign report') }
  }

  function applyFilters(event: FormEvent) {
    event.preventDefault(); setFilters(draft)
    void loadCampaigns(draft).catch(reason => setError(reason instanceof Error ? reason.message : 'Could not filter campaigns'))
  }

  const money = (paise: number) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(paise / 100)
  const availableAgents = agents.filter(agent => agent.organization_id === Number(form.organization_id) && agent.status === 'active' && agent.direction === 'outbound')

  return <main className="campaign-shell"><header className="campaign-top"><strong>CALL FORCE <i>AI</i></strong><div>{permissions.includes('dashboard.view')&&<button onClick={onDashboard}>Dashboard</button>}<button onClick={onOrganizations}>Organizations</button><button onClick={onAgents}>Agents</button>{permissions.includes('packages.manage')&&<button onClick={onPackages}>Packages & payments</button>}{permissions.includes('finance.view')&&<button onClick={onFinance}>Finance</button>}{permissions.includes('admins.manage')&&<button onClick={onAdmins}>Staff users</button>}<span>Campaigns</span><button onClick={onSignOut}>Sign out</button></div></header>
    <section className="campaign-content"><div className="campaign-heading"><div><small>OUTBOUND OPERATIONS</small><h1>Campaigns</h1><p>Upload contacts and run a queued fake dialer campaign.</p></div></div>
      {notice&&<p className="campaign-notice">{notice}<button onClick={()=>setNotice('')}>Dismiss</button></p>}{error&&<p className="campaign-error" role="alert">{error}</p>}
      <form className="campaign-upload" onSubmit={upload}><h2>New campaign</h2><p>CSV and XLSX files up to 10 MB, with a phone or phone_e164 column; maximum 20,000 contacts. Numbers must use E.164, such as +14155550123.</p><div className="campaign-form-grid"><label>Campaign name<input required minLength={2} value={form.name} onChange={event=>setForm({...form,name:event.target.value})}/></label><label>Organization<select required value={form.organization_id} onChange={event=>setForm({...form,organization_id:event.target.value,agent_id:''})}><option value="">Select organization</option>{organizations.map(org=><option key={org.id} value={org.id}>{org.name}</option>)}</select></label><label>Outbound agent<select required value={form.agent_id} onChange={event=>setForm({...form,agent_id:event.target.value})}><option value="">Select agent</option>{availableAgents.map(agent=><option key={agent.id} value={agent.id}>{agent.name}</option>)}</select></label><label>Outbound number (E.164)<input type="tel" pattern="[+][1-9][0-9]{1,14}" placeholder="+14155550123" value={form.outbound_number} onChange={event=>setForm({...form,outbound_number:event.target.value})} required/></label><label>Contact file<input type="file" accept=".csv,.xlsx,text/csv" onChange={event=>setFile(event.target.files?.[0]??null)} required/></label></div><button className="campaign-primary">Upload contacts</button></form>
      <form className="campaign-filters" onSubmit={applyFilters}><select value={draft.organization_id} onChange={event=>setDraft({...draft,organization_id:event.target.value})}><option value="">All organizations</option>{organizations.map(org=><option key={org.id} value={org.id}>{org.name}</option>)}</select><select value={draft.status} onChange={event=>setDraft({...draft,status:event.target.value})}><option value="">Any status</option>{['draft','running','paused','stopped','completed'].map(status=><option key={status} value={status}>{status}</option>)}</select><label>From<input type="date" value={draft.created_from} onChange={event=>setDraft({...draft,created_from:event.target.value})}/></label><label>To<input type="date" value={draft.created_to} onChange={event=>setDraft({...draft,created_to:event.target.value})}/></label><button className="campaign-secondary">Filter history</button></form>
      <div className="campaign-layout"><section className="campaign-panel"><h2>Campaign history</h2><div className="campaign-table-wrap"><table className="campaign-table"><thead><tr><th>Campaign</th><th>Organization / agent</th><th>Status</th><th>Contacts</th><th>Controls</th></tr></thead><tbody>{campaigns.map(campaign=><tr key={campaign.id} className={campaign.id===selectedId?'campaign-selected':''}><td><button className="campaign-link" onClick={()=>void loadDetail(campaign.id)}>{campaign.name}</button><small>{new Date(campaign.created_at).toLocaleDateString()}</small></td><td>{campaign.organization?.name}<small>{campaign.agent?.name}</small></td><td><span className={'campaign-pill '+campaign.status}>{campaign.status}</span></td><td>{campaign.ended_count+campaign.declined_count+campaign.unanswered_count+campaign.failed_count+campaign.cancelled_count} / {campaign.contacts_count}</td><td className="campaign-actions">{campaign.status==='draft'&&<button onClick={()=>void control('start',campaign)}>Start</button>}{campaign.status==='running'&&<button onClick={()=>void control('pause',campaign)}>Pause</button>}{campaign.status==='paused'&&<button onClick={()=>void control('resume',campaign)}>Resume</button>}{['draft','running','paused'].includes(campaign.status)&&<button className="campaign-stop" onClick={()=>void control('stop',campaign)}>Stop</button>}</td></tr>)}</tbody></table>{campaigns.length===0&&<p className="campaign-empty">No campaign history yet.</p>}</div></section>
      {selected&&<section className="campaign-panel campaign-report"><div className="campaign-report-head"><div><h2>{selected.name}</h2><span className={'campaign-pill '+(progress?.status??selected.status)}>{progress?.status??selected.status}</span><small>From {selected.outbound_number||'outbound number not set'}</small></div><div><button className="campaign-secondary" onClick={()=>void loadDetail(selected.id)}>Refresh report</button><button className="campaign-secondary" onClick={()=>void exportReport(selected)}>Export CSV</button></div></div>{progress&&<><div className="campaign-progress"><div><span style={{width:progress.progress_percent+'%'}}/></div><b>{progress.progress_percent}%</b></div><div className="campaign-stats"><span>Total <b>{progress.total}</b></span><span>Pending <b>{progress.contacts.pending}</b></span><span>Dialing <b>{progress.contacts.dialing}</b></span><span>In progress <b>{progress.contacts.in_progress}</b></span><span>Ended <b>{progress.contacts.ended}</b></span><span>Declined <b>{progress.contacts.declined}</b></span><span>Unanswered <b>{progress.contacts.unanswered}</b></span><span>Failed <b>{progress.contacts.failed}</b></span><span>Cancelled <b>{progress.contacts.cancelled}</b></span><span>Duration <b>{progress.duration_seconds}s</b></span><span>Revenue <b>{money(progress.revenue_paise)}</b></span><span>Cost <b>{money(progress.cost_paise)}</b></span></div><div className="campaign-table-wrap"><table className="campaign-table"><thead><tr><th>Contact</th><th>Context / custom data</th><th>Status</th><th>Attempts</th><th>Duration</th></tr></thead><tbody>{contacts.map(contact=><tr key={contact.id}><td>{contact.name||'—'}<small>{contact.phone_e164}</small></td><td>{contact.context||'—'}<small>{Object.entries(contact.custom_fields??{}).map(([key,value])=>`${key}: ${value}`).join(' · ')}</small></td><td><span className={'campaign-pill '+contact.status}>{contact.status.replace('_',' ')}</span>{contact.last_error&&<small>{contact.last_error}</small>}</td><td>{contact.attempts}</td><td>{contact.duration_seconds}s</td></tr>)}</tbody></table>{contacts.length===0&&<p className="campaign-empty">No contacts.</p>}</div></>}</section>}
      </div>
    </section>
  </main>
}
