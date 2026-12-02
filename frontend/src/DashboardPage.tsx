import { useEffect, useState } from 'react'
import './DashboardPage.css'

type Month = { month: string; label: string; revenue_paise: number; cost_paise: number; profit_paise: number }
type Dashboard = { active_organizations: number; inactive_organizations: number; active_agents: number; calls_this_month: number; revenue_this_month_paise: number; cost_this_month_paise: number; profit_this_month_paise: number; monthly_trend: Month[] }
const api = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

export default function DashboardPage({ token, permissions, onOrganizations, onAgents, onPackages, onFinance, onCampaigns, onAdmins, onSignOut }: { token: string; permissions: string[]; onOrganizations: () => void; onAgents: () => void; onPackages: () => void; onFinance: () => void; onCampaigns: () => void; onAdmins: () => void; onSignOut: () => void }) {
  const [data, setData] = useState<Dashboard | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    void fetch(api + '/dashboard', { headers: { Accept: 'application/json', Authorization: 'Bearer ' + token } })
      .then(async response => {
        const payload = await response.json()
        if (!response.ok) throw new Error(payload?.message ?? 'Could not load dashboard')
        setData(payload.data)
      })
      .catch(reason => setError(reason instanceof Error ? reason.message : 'Could not load dashboard'))
  }, [token])

  const money = (paise: number) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(paise / 100)
  const chart = data?.monthly_trend ?? []
  const maxValue = Math.max(1, ...chart.flatMap(month => [month.revenue_paise, month.cost_paise]))
  const chartTop = 20
  const baseline = 205
  const chartHeight = baseline - chartTop
  const barWidth = 17
  const groupWidth = 78

  return <main className="dashboard-shell"><header className="dashboard-top"><strong>CALL FORCE <i>AI</i></strong><div><span>Dashboard</span>{permissions.includes('campaigns.manage')&&<button onClick={onCampaigns}>Campaigns</button>}<button onClick={onOrganizations}>Organizations</button><button onClick={onAgents}>Agents</button><button onClick={onPackages}>Packages & payments</button>{permissions.includes('finance.view')&&<button onClick={onFinance}>Finance</button>}{permissions.includes('admins.manage')&&<button onClick={onAdmins}>Staff users</button>}<button onClick={onSignOut}>Sign out</button></div></header>
    <section className="dashboard-content"><div className="dashboard-heading"><div><small>PLATFORM OVERVIEW</small><h1>Dashboard</h1><p>Current platform activity and financial performance.</p></div><span>{new Intl.DateTimeFormat('en-IN', { month: 'long', year: 'numeric' }).format(new Date())}</span></div>
      {error&&<p className="dashboard-error" role="alert">{error}</p>}
      <div className="dashboard-cards"><article><small>Active organizations</small><b>{data?.active_organizations??'—'}</b></article><article><small>Inactive organizations</small><b>{data?.inactive_organizations??'—'}</b></article><article><small>Active agents</small><b>{data?.active_agents??'—'}</b></article><article><small>Calls this month</small><b>{data?.calls_this_month??'—'}</b></article><article><small>Revenue this month</small><b>{data?money(data.revenue_this_month_paise):'—'}</b></article><article><small>Cost this month</small><b>{data?money(data.cost_this_month_paise):'—'}</b></article><article><small>Profit / loss this month</small><b className={(data?.profit_this_month_paise??0)>=0?'dashboard-positive':'dashboard-negative'}>{data?money(data.profit_this_month_paise):'—'}</b></article></div>
      <section className="dashboard-chart-panel"><div className="dashboard-chart-heading"><div><h2>Revenue vs cost</h2><p>Monthly totals for the last 12 months</p></div><div className="dashboard-legend"><span><i className="revenue-key"/>Revenue</span><span><i className="cost-key"/>Cost</span></div></div>
        <div className="dashboard-chart-scroll"><svg className="dashboard-chart" viewBox="0 0 1000 260" role="img" aria-label="Monthly revenue and cost comparison chart">
          {[0,1,2,3].map(line=>{const y=chartTop+line*(chartHeight/3);return <g key={line}><line x1="44" x2="986" y1={y} y2={y} stroke="#e7eee9"/><text x="34" y={y+4} textAnchor="end" fill="#87938c" fontSize="10">{Math.round((maxValue*(3-line))/3/100)}</text></g>})}
          {chart.map((month,index)=>{const x=52+index*groupWidth;const revenueHeight=month.revenue_paise/maxValue*chartHeight;const costHeight=month.cost_paise/maxValue*chartHeight;return <g key={month.month}><rect x={x+12} y={baseline-revenueHeight} width={barWidth} height={revenueHeight} rx="3" fill="#16835f"><title>{month.label} revenue: {money(month.revenue_paise)}</title></rect><rect x={x+31} y={baseline-costHeight} width={barWidth} height={costHeight} rx="3" fill="#e9a34a"><title>{month.label} cost: {money(month.cost_paise)}</title></rect><text x={x+30} y="229" textAnchor="middle" fill="#718078" fontSize="10">{month.label}</text></g>})}
        </svg></div>
      </section>
    </section>
  </main>
}
