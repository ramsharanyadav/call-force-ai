import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import './FinancePage.css'
import AppHeader from './AppHeader'

type Organization = { id: number; name: string }
type Call = { id: number; call_reference: string; organization?: { name: string }; agent?: { name: string } | null; direction: string; status: string; started_at: string; duration_seconds: number; cost_paise: number; revenue_paise: number; profit_paise: number }
type Totals = { calls_count: number; cost_paise: number; revenue_paise: number; profit_paise: number; margin_bps: number | null; organizations: Array<{ organization_id: number; organization_name: string; calls_count: number; cost_paise: number; revenue_paise: number; profit_paise: number; margin_bps: number | null }> }
type Filters = { organization_id: string; status: string; direction: string; started_from: string; started_to: string; profit_filter: string }
const blank: Filters = { organization_id: '', status: '', direction: '', started_from: '', started_to: '', profit_filter: '' }
const api = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

export default function FinancePage({ token, permissions, onOrganizations, onAgents, onPackages, onCampaigns, onDashboard, onAdmins, onSignOut }: { token: string; permissions: string[]; onOrganizations: () => void; onAgents: () => void; onPackages: () => void; onCampaigns: () => void; onDashboard: () => void; onAdmins: () => void; onSignOut: () => void }) {
  const [organizations, setOrganizations] = useState<Organization[]>([])
  const [filters, setFilters] = useState(blank)
  const [draft, setDraft] = useState(blank)
  const [totals, setTotals] = useState<Totals | null>(null)
  const [calls, setCalls] = useState<Call[]>([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [error, setError] = useState('')

  const request = useCallback(async (path: string) => {
    const response = await fetch(api + path, { headers: { Accept: 'application/json', Authorization: 'Bearer ' + token } })
    const payload = await response.json()
    if (!response.ok) throw new Error(payload?.message ?? 'Request failed')
    return payload
  }, [token])

  function queryString(applied: Filters, targetPage = 1) {
    const query = new URLSearchParams({ page: String(targetPage), per_page: '20' })
    Object.entries(applied).forEach(([key, value]) => { if (value) query.set(key, value) })
    return query.toString()
  }

  async function load(applied = filters, targetPage = page) {
    setError('')
    try {
      const query = queryString(applied, targetPage)
      const [summary, rows] = await Promise.all([request('/finance/summary?' + query), request('/finance/calls?' + query)])
      setTotals(summary.data)
      setCalls(rows.data)
      setPage(rows.meta.current_page)
      setLastPage(rows.meta.last_page)
    } catch (e) { setError(e instanceof Error ? e.message : 'Could not load finance reports') }
  }

  useEffect(() => {
    void request('/organizations?per_page=100').then(result => setOrganizations(result.data.map((org: Organization) => ({ id: org.id, name: org.name })))).catch(() => {})
    void Promise.all([
      request('/finance/summary?page=1&per_page=20'),
      request('/finance/calls?page=1&per_page=20'),
    ]).then(([summary, rows]) => {
      setTotals(summary.data)
      setCalls(rows.data)
      setPage(rows.meta.current_page)
      setLastPage(rows.meta.last_page)
    }).catch(e => setError(e instanceof Error ? e.message : 'Could not load finance reports'))
  }, [request])

  const money = (paise: number) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(paise / 100)
  const margin = (bps: number | null) => bps === null ? '—' : (bps / 100).toFixed(2) + '%'

  function apply(event: FormEvent) {
    event.preventDefault()
    setFilters(draft)
    void load(draft, 1)
  }

  async function exportCsv() {
    const response = await fetch(api + '/finance/export?' + queryString(filters), { headers: { Accept: 'text/csv', Authorization: 'Bearer ' + token } })
    if (!response.ok) { setError('Could not export finance report'); return }
    const blob = await response.blob()
    const link = document.createElement('a')
    link.href = URL.createObjectURL(blob)
    link.download = 'finance-call-ledger.csv'
    link.click()
    URL.revokeObjectURL(link.href)
  }

  return <main className="finance-shell"><AppHeader current="Finance" permissions={permissions} onDashboard={onDashboard} onCampaigns={onCampaigns} onOrganizations={onOrganizations} onAgents={onAgents} onPackages={onPackages} onFinance={()=>{}} onAdmins={onAdmins} onSignOut={onSignOut}/>
    <section className="finance-content"><div className="finance-heading"><div><small>PLATFORM FINANCE</small><h1>Call ledger</h1><p>Review call cost, revenue, profit, and organization margins.</p></div><button className="finance-primary" onClick={()=>void exportCsv()}>Export CSV</button></div>
      {error&&<p className="finance-error" role="alert">{error}</p>}
      <form className="finance-filters" onSubmit={apply}><select value={draft.organization_id} onChange={e=>setDraft({...draft,organization_id:e.target.value})}><option value="">All organizations</option>{organizations.map(org=><option key={org.id} value={org.id}>{org.name}</option>)}</select><select value={draft.status} onChange={e=>setDraft({...draft,status:e.target.value})}><option value="">Any call status</option>{['answered','declined','unanswered','failed'].map(status=><option key={status} value={status}>{status}</option>)}</select><select value={draft.direction} onChange={e=>setDraft({...draft,direction:e.target.value})}><option value="">Any direction</option><option value="inbound">Inbound</option><option value="outbound">Outbound</option></select><label>From<input type="date" value={draft.started_from} onChange={e=>setDraft({...draft,started_from:e.target.value})}/></label><label>To<input type="date" value={draft.started_to} onChange={e=>setDraft({...draft,started_to:e.target.value})}/></label><select value={draft.profit_filter} onChange={e=>setDraft({...draft,profit_filter:e.target.value})}><option value="">Profit and loss</option><option value="profit">Profit only</option><option value="loss">Loss only</option><option value="break_even">Break even</option></select><button className="finance-secondary">Apply filters</button></form>
      <div className="finance-cards"><article><small>Calls</small><b>{totals?.calls_count??0}</b></article><article><small>Revenue</small><b>{money(totals?.revenue_paise??0)}</b></article><article><small>Cost</small><b>{money(totals?.cost_paise??0)}</b></article><article><small>Profit / loss</small><b className={(totals?.profit_paise??0)>=0?'positive':'negative'}>{money(totals?.profit_paise??0)}</b></article><article><small>Margin</small><b>{margin(totals?.margin_bps??null)}</b></article></div>
      <div className="finance-panel"><h2>Organization totals</h2><div className="finance-table-wrap"><table className="finance-table"><thead><tr><th>Organization</th><th>Calls</th><th>Revenue</th><th>Cost</th><th>Profit / loss</th><th>Margin</th></tr></thead><tbody>{totals?.organizations.map(org=><tr key={org.organization_id}><td>{org.organization_name}</td><td>{org.calls_count}</td><td>{money(org.revenue_paise)}</td><td>{money(org.cost_paise)}</td><td className={org.profit_paise>=0?'positive':'negative'}>{money(org.profit_paise)}</td><td>{margin(org.margin_bps)}</td></tr>)}</tbody></table>{!totals?.organizations.length&&<p className="finance-empty">No call ledger rows yet.</p>}</div></div>
      <div className="finance-panel"><h2>Per-call ledger</h2><div className="finance-table-wrap"><table className="finance-table"><thead><tr><th>Call</th><th>Organization / agent</th><th>Direction / status</th><th>Started</th><th>Duration</th><th>Revenue</th><th>Cost</th><th>Profit / loss</th></tr></thead><tbody>{calls.map(call=><tr key={call.id}><td>{call.call_reference}</td><td>{call.organization?.name??'—'}<small>{call.agent?.name??'—'}</small></td><td>{call.direction}<small>{call.status}</small></td><td>{new Date(call.started_at).toLocaleString()}</td><td>{call.duration_seconds}s</td><td>{money(call.revenue_paise)}</td><td>{money(call.cost_paise)}</td><td className={call.profit_paise>=0?'positive':'negative'}>{money(call.profit_paise)}</td></tr>)}</tbody></table>{calls.length===0&&<p className="finance-empty">No call ledger rows yet.</p>}</div><footer className="finance-pagination"><span>Page {page} of {lastPage}</span><div><button disabled={page<=1} onClick={()=>void load(filters,page-1)}>Previous</button><button disabled={page>=lastPage} onClick={()=>void load(filters,page+1)}>Next</button></div></footer></div>
    </section>
  </main>
}
