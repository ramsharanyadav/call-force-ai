
import { useCallback, useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import './PackagesPage.css'
import AppHeader from './AppHeader'

type PackageRow = { id: number; name: string; description: string | null; price_paise: number; credit_paise: number; validity_days: number | null; is_active: boolean }
type Org = { id: number; name: string }
type Purchase = { id: number; organization_id: number; organization_name: string | null; package_name: string; amount_paise: number; credit_paise: number; currency: string; status: string; gateway: string | null; paid_at: string | null; created_at: string }
type Tab = 'packages' | 'purchases' | 'checkout'
type Filter = { search: string; is_active: string; organization_id: string; status: string; created_from: string; created_to: string; purchase_id: string }
type Form = { name: string; description: string; price_paise: string; credit_paise: string; validity_days: string; is_active: boolean }

const api = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'
const emptyForm: Form = { name: '', description: '', price_paise: '', credit_paise: '', validity_days: '', is_active: true }
const emptyFilter: Filter = { search: '', is_active: '', organization_id: '', status: '', created_from: '', created_to: '', purchase_id: '' }

export default function PackagesPage({ token, permissions, onOrganizations, onAgents, onFinance, onDashboard, onCampaigns, onAdmins, onSignOut }: { token: string; permissions: string[]; onOrganizations: () => void; onAgents: () => void; onFinance: () => void; onDashboard: () => void; onCampaigns: () => void; onAdmins: () => void; onSignOut: () => void }) {
  const paymentReturn = /^\/payments\/(success|cancel)$/.test(window.location.pathname)
  const returnedPurchaseId = paymentReturn ? new URLSearchParams(window.location.search).get('purchase_id') ?? '' : ''
  const initialHistoryFilter: Filter = { ...emptyFilter, purchase_id: /^\d+$/.test(returnedPurchaseId) ? returnedPurchaseId : '' }

  const [tab, setTab] = useState<Tab>(paymentReturn ? 'purchases' : 'packages')
  const [packages, setPackages] = useState<PackageRow[]>([])
  const [purchases, setPurchases] = useState<Purchase[]>([])
  const [orgs, setOrgs] = useState<Org[]>([])
  const [filters, setFilters] = useState<Filter>(initialHistoryFilter)
  const [draft, setDraft] = useState<Filter>(initialHistoryFilter)
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [editing, setEditing] = useState<PackageRow | null | false>(false)
  const [form, setForm] = useState(emptyForm)
  const [notice, setNotice] = useState(paymentReturn ? 'Returned from Stripe. Purchase status below reflects the latest webhook update.' : '')
  const [error, setError] = useState('')
  const [gateway, setGateway] = useState<{ provider: string; configured: boolean; webhook_configured: boolean; publishable_key_masked: string | null; minimum_charge_paise: number } | null>(null)
  const [organizationId, setOrganizationId] = useState('')
  const [packageId, setPackageId] = useState('')
  const [checkoutBusy, setCheckoutBusy] = useState(false)
  const [gatewayForm, setGatewayForm] = useState({ publishable_key: '', secret_key: '', webhook_secret: '' })
  const [showGatewayForm, setShowGatewayForm] = useState(false)
  const [savingGateway, setSavingGateway] = useState(false)

  const canManage = permissions.includes('packages.manage')
  const canConfigure = permissions.includes('payments.configure')

  const request = useCallback(async (path: string, options: RequestInit = {}) => {
    const r = await fetch(api + path, {
      ...options,
      headers: {
        Accept: 'application/json',
        Authorization: 'Bearer ' + token,
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...options.headers,
      },
    })

    const data = r.status === 204 ? null : await r.json()

    if (!r.ok) throw new Error(data?.message ?? 'Request failed')

    return data
  }, [token])

  const loadPackages = useCallback(async (next = 1, applied: Filter = emptyFilter) => {
    const q = new URLSearchParams({ page: String(next), per_page: '20' })

    Object.entries(applied)
      .filter(([k]) => k === 'search' || k === 'is_active')
      .forEach(([k, v]) => {
        if (v) q.set(k, v)
      })

    try {
      const p = await request('/packages?' + q)
      setPackages(p.data)
      setPage(p.meta.current_page)
      setLastPage(p.meta.last_page)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Could not load packages')
    }
  }, [request])

  const loadPurchases = useCallback(async (next = 1, applied: Filter = emptyFilter) => {
    const q = new URLSearchParams({ page: String(next), per_page: '20' })

    Object.entries(applied)
      .filter(([k]) => k !== 'search' && k !== 'is_active')
      .forEach(([k, v]) => {
        if (v) q.set(k, v)
      })

    try {
      const p = await request('/package-purchases?' + q)
      setPurchases(p.data)
      setPage(p.meta.current_page)
      setLastPage(p.meta.last_page)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Could not load purchase history')
    }
  }, [request])

  useEffect(() => {
    void request('/packages?page=1&per_page=20')
      .then(p => {
        setPackages(p.data)
        setPage(p.meta.current_page)
        setLastPage(p.meta.last_page)
      })
      .catch(e => setError(e instanceof Error ? e.message : 'Could not load packages'))

    void request('/organizations?per_page=100')
      .then(p => setOrgs(p.data.map((o: Org) => ({ id: o.id, name: o.name }))))
      .catch(() => {})
  }, [request])

  useEffect(() => {
    void request('/payments/gateway')
      .then(p => setGateway(p.data))
      .catch(() => {})
  }, [request])

  useEffect(() => {
    if (tab !== 'purchases') return

    let active = true
    const query = new URLSearchParams({ page: '1', per_page: '20' })
    Object.entries(filters)
      .filter(([key]) => key !== 'search' && key !== 'is_active')
      .forEach(([key, value]) => {
        if (value) query.set(key, value)
      })
    const updatePurchases = (p: { data: Purchase[]; meta: { current_page: number; last_page: number } }) => {
      if (!active) return
      setPurchases(p.data)
      setPage(p.meta.current_page)
      setLastPage(p.meta.last_page)
    }

    if (paymentReturn && returnedPurchaseId) {
      void request('/payments/checkout-status?purchase_id=' + encodeURIComponent(returnedPurchaseId))
        .then(result => {
          if (!active) return
          const status = result.data.status
          setNotice(
            status === 'paid'
              ? 'Payment confirmed by Stripe. Wallet credit has been applied.'
              : status === 'cancelled'
                ? 'This Stripe checkout expired before payment.'
                : 'Stripe still reports this payment as pending.'
          )
        })
        .catch(e => {
          if (active) setNotice(e instanceof Error ? e.message : 'Stripe could not confirm this payment yet.')
        })
        .then(() => request('/package-purchases?' + query))
        .then(updatePurchases)
        .catch(e => {
          if (active) setError(e instanceof Error ? e.message : 'Could not load purchase history')
        })
    } else {
      void request('/package-purchases?' + query)
        .then(updatePurchases)
        .catch(e => {
          if (active) setError(e instanceof Error ? e.message : 'Could not load purchase history')
        })
    }

    return () => { active = false }
  }, [tab, paymentReturn, returnedPurchaseId, request, filters])

  const money = (paise: number) =>
    new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(paise / 100)

  function edit(item?: PackageRow) {
    setEditing(item ?? null)
    setForm(item ? {
      name: item.name,
      description: item.description ?? '',
      price_paise: String(item.price_paise),
      credit_paise: String(item.credit_paise),
      validity_days: item.validity_days ? String(item.validity_days) : '',
      is_active: item.is_active,
    } : { ...emptyForm })
  }

  async function save(e: FormEvent) {
    e.preventDefault()
    setError('')

    const body = {
      ...form,
      price_paise: Number(form.price_paise),
      credit_paise: Number(form.credit_paise),
      validity_days: form.validity_days ? Number(form.validity_days) : null,
    }

    try {
      await request(editing ? '/packages/' + editing.id : '/packages', {
        method: editing ? 'PUT' : 'POST',
        body: JSON.stringify(body),
      })

      setEditing(false)
      setNotice(editing ? 'Package updated.' : 'Package created.')
      await loadPackages(page, filters)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Could not save package')
    }
  }

  async function remove(item: PackageRow) {
    if (!confirm('Archive ' + item.name + '?')) return

    setError('')

    try {
      await request('/packages/' + item.id, { method: 'DELETE' })
      setNotice('Package archived.')
      await loadPackages(page, filters)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Could not archive package')
    }
  }

  async function startCheckout() {
    setError('')
    setCheckoutBusy(true)

    try {
      const p = await request('/payments/checkout', {
        method: 'POST',
        body: JSON.stringify({
          organization_id: Number(organizationId),
          package_id: Number(packageId),
          idempotency_key: crypto.randomUUID(),
        }),
      })

      const checkoutUrl = new URL(p.checkout_url)

      if (checkoutUrl.protocol !== 'https:' || checkoutUrl.hostname !== 'checkout.stripe.com') {
        throw new Error('Stripe returned an invalid checkout URL')
      }

      window.location.assign(checkoutUrl.toString())
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Could not start checkout')
      setCheckoutBusy(false)
    }
  }

  async function saveGateway(e: FormEvent) {
    e.preventDefault()
    setError('')
    setSavingGateway(true)

    const credentials = Object.fromEntries(
      Object.entries(gatewayForm)
        .filter(([, value]) => value.trim() !== '')
        .map(([key, value]) => [key, value.trim()])
    )

    if (Object.keys(credentials).length === 0) {
      setError('Enter at least one key to update.')
      setSavingGateway(false)
      return
    }

    try {
      const p = await request('/payments/gateway', {
        method: 'PUT',
        body: JSON.stringify(credentials),
      })

      setGateway(p.data)
      setGatewayForm({ publishable_key: '', secret_key: '', webhook_secret: '' })
      setShowGatewayForm(false)
      setNotice('Stripe configuration saved securely.')
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Could not save gateway configuration')
    } finally {
      setSavingGateway(false)
    }
  }

  function apply(e: FormEvent) {
    e.preventDefault()
    setError('')
    setFilters(draft)
    setPage(1)

    if (tab === 'packages') {
      void loadPackages(1, draft)
    } else {
      void loadPurchases(1, draft)
    }
  }

  return (
    <main className="packages-shell">
      <AppHeader
        current="Packages & payments"
        permissions={permissions}
        onDashboard={onDashboard}
        onCampaigns={onCampaigns}
        onOrganizations={onOrganizations}
        onAgents={onAgents}
        onPackages={() => {}}
        onFinance={onFinance}
        onAdmins={onAdmins}
        onSignOut={onSignOut}
      />

      <section className="packages-content">
        <div className="packages-heading">
          <div>
            <small>PLATFORM FINANCE</small>
            <h1>Packages</h1>
            <p>Manage wallet-credit offers and review purchase history.</p>
          </div>

          <div className="pkg-heading-actions" style={{ display: 'flex', gap: 8 }}>
            {canConfigure && (
              <button className="pkg-secondary" onClick={() => setShowGatewayForm(true)}>
                Configure Stripe
              </button>
            )}
            {tab === 'packages' && canManage && (
              <button className="pkg-primary" onClick={() => edit()}>
                Add package
              </button>
            )}
          </div>
        </div>

        {notice && (
          <p className="pkg-notice">
            {notice}
            <button onClick={() => setNotice('')}>Dismiss</button>
          </p>
        )}

        {error && <p className="pkg-error" role="alert">{error}</p>}

        <div className="pkg-tabs">
          <button className={tab === 'packages' ? 'selected' : ''} onClick={() => setTab('packages')}>
            Package catalog
          </button>
          <button className={tab === 'purchases' ? 'selected' : ''} onClick={() => setTab('purchases')}>
            Purchase history
          </button>
          {permissions.includes('payments.manage') && (
            <button className={tab === 'checkout' ? 'selected' : ''} onClick={() => setTab('checkout')}>
              Payments
            </button>
          )}
        </div>

        {tab !== 'checkout' && (
          <form className="pkg-filters" onSubmit={apply}>
            {tab === 'packages' ? (
              <>
                <input
                  placeholder="Search packages"
                  value={draft.search}
                  onChange={e => setDraft({ ...draft, search: e.target.value })}
                />
                <select value={draft.is_active} onChange={e => setDraft({ ...draft, is_active: e.target.value })}>
                  <option value="">Any availability</option>
                  <option value="1">Active</option>
                  <option value="0">Inactive</option>
                </select>
              </>
            ) : (
              <>
                <input
                  type="number"
                  min="1"
                  placeholder="Purchase ID"
                  value={draft.purchase_id}
                  onChange={e => setDraft({ ...draft, purchase_id: e.target.value })}
                />
                <select value={draft.organization_id} onChange={e => setDraft({ ...draft, organization_id: e.target.value })}>
                  <option value="">All organizations</option>
                  {orgs.map(o => <option value={o.id} key={o.id}>{o.name}</option>)}
                </select>
                <select value={draft.status} onChange={e => setDraft({ ...draft, status: e.target.value })}>
                  <option value="">Any purchase status</option>
                  {['pending', 'paid', 'failed', 'cancelled'].map(s => <option key={s} value={s}>{s}</option>)}
                </select>
                <label>
                  From
                  <input type="date" value={draft.created_from} onChange={e => setDraft({ ...draft, created_from: e.target.value })} />
                </label>
                <label>
                  To
                  <input type="date" value={draft.created_to} onChange={e => setDraft({ ...draft, created_to: e.target.value })} />
                </label>
              </>
            )}
            <button className="pkg-secondary">Apply filters</button>
          </form>
        )}

        {tab === 'packages' ? (
          <div className="pkg-table-wrap">
            <table className="pkg-table">
              <thead>
                <tr>
                  <th>Package</th><th>Price</th><th>Wallet credit</th><th>Validity</th><th>Status</th><th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {packages.map(p => (
                  <tr key={p.id}>
                    <td><b>{p.name}</b><small>{p.description || '—'}</small></td>
                    <td>{money(p.price_paise)}</td>
                    <td>{money(p.credit_paise)}</td>
                    <td>{p.validity_days ? p.validity_days + ' days' : 'No expiry'}</td>
                    <td><span className={'pkg-pill ' + (p.is_active ? 'active' : 'inactive')}>{p.is_active ? 'Active' : 'Inactive'}</span></td>
                    <td>
                      {canManage && (
                        <div className="pkg-actions">
                          <button onClick={() => edit(p)}>Edit</button>
                          <button className="pkg-danger" onClick={() => void remove(p)}>Archive</button>
                        </div>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            {packages.length === 0 && <p className="pkg-empty">No packages found.</p>}
          </div>
        ) : tab === 'purchases' ? (
          <div className="pkg-table-wrap">
            <table className="pkg-table">
              <thead>
                <tr>
                  <th>Organization</th><th>Package</th><th>Amount</th><th>Wallet credit</th><th>Status</th><th>Gateway</th><th>Purchased</th>
                </tr>
              </thead>
              <tbody>
                {purchases.map(p => (
                  <tr key={p.id}>
                    <td>{p.organization_name || 'Organization #' + p.organization_id}</td>
                    <td><b>{p.package_name}</b></td>
                    <td>{money(p.amount_paise)}</td>
                    <td>{money(p.credit_paise)}</td>
                    <td><span className={'pkg-pill ' + p.status}>{p.status}</span></td>
                    <td>{p.gateway || '—'}</td>
                    <td>{new Date(p.created_at).toLocaleDateString()}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {purchases.length === 0 && <p className="pkg-empty">No package purchases yet.</p>}
          </div>
        ) : (
          <div className="pkg-table-wrap">
            <h2>Start a wallet top-up</h2>
            <p>Checkout uses {gateway?.provider ?? 'configured provider'} in test mode. On return, the API checks the Stripe session and credits the wallet only after Stripe confirms payment. Webhook setup is optional.</p>
            <p>
              Checkout status: {gateway?.configured ? 'Ready' : 'Needs Stripe secret key'} ·
              Webhook: {gateway?.webhook_configured ? 'Configured' : 'Not configured (return verification enabled)'} ·
              Publishable key: {gateway?.publishable_key_masked ?? 'Not set'} ·
              Minimum price: {money(gateway?.minimum_charge_paise ?? 50)}
            </p>
            <div className="pkg-filters">
              <select value={organizationId} onChange={e => setOrganizationId(e.target.value)}>
                <option value="">Select organization</option>
                {orgs.map(o => <option key={o.id} value={o.id}>{o.name}</option>)}
              </select>
              <select value={packageId} onChange={e => setPackageId(e.target.value)}>
                <option value="">Select package</option>
                {packages.filter(p => p.is_active).map(p => (
                  <option key={p.id} value={p.id}>{p.name} · {money(p.price_paise)}</option>
                ))}
              </select>
              <button className="pkg-primary" disabled={!organizationId || !packageId || checkoutBusy} onClick={() => void startCheckout()}>
                {checkoutBusy ? 'Preparing checkout…' : 'Create Stripe checkout'}
              </button>
            </div>
          </div>
        )}

        <footer className="pkg-pagination">
          <span>Page {page} of {lastPage}</span>
          <div>
            <button disabled={page <= 1} onClick={() => tab === 'packages' ? void loadPackages(page - 1, filters) : void loadPurchases(page - 1, filters)}>
              Previous
            </button>
            <button disabled={page >= lastPage} onClick={() => tab === 'packages' ? void loadPackages(page + 1, filters) : void loadPurchases(page + 1, filters)}>
              Next
            </button>
          </div>
        </footer>
      </section>

      {editing !== false && (
        <div className="pkg-overlay">
          <form className="pkg-modal" onSubmit={save}>
            <button className="pkg-close" type="button" onClick={() => setEditing(false)}>×</button>
            <small>PACKAGE SETTINGS</small>
            <h2>{editing ? 'Edit package' : 'Add package'}</h2>
            <label>Name<input required minLength={2} value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} /></label>
            <label>Description<textarea value={form.description} onChange={e => setForm({ ...form, description: e.target.value })} /></label>
            <div className="pkg-two">
              <label>
                Price (paise)
                <input type="number" min={gateway?.minimum_charge_paise ?? 50} step="1" required value={form.price_paise} onChange={e => setForm({ ...form, price_paise: e.target.value })} />
                <small>Stripe INR minimum: 50 paise (₹0.50).</small>
              </label>
              <label>
                Wallet credit (paise)
                <input type="number" min="1" step="1" required value={form.credit_paise} onChange={e => setForm({ ...form, credit_paise: e.target.value })} />
              </label>
            </div>
            <label>
              Validity in days
              <input type="number" min="1" max="3650" step="1" value={form.validity_days} onChange={e => setForm({ ...form, validity_days: e.target.value })} placeholder="Optional" />
            </label>
            <label className="pkg-check">
              <input type="checkbox" checked={form.is_active} onChange={e => setForm({ ...form, is_active: e.target.checked })} />
              Available for purchase
            </label>
            <div className="pkg-modal-actions">
              <button type="button" className="pkg-secondary" onClick={() => setEditing(false)}>Cancel</button>
              <button className="pkg-primary">{editing ? 'Save changes' : 'Create package'}</button>
            </div>
          </form>
        </div>
      )}

      {showGatewayForm && (
        <div className="pkg-overlay">
          <form className="pkg-modal" onSubmit={saveGateway}>
            <button className="pkg-close" type="button" onClick={() => setShowGatewayForm(false)}>×</button>
            <small>PAYMENT PROVIDER</small>
            <h2>Stripe test keys</h2>
            <p>Keys are encrypted in the database. Existing values are never returned; leave a field blank to keep its current value.</p>
            <label>Publishable key<input autoComplete="off" type="password" value={gatewayForm.publishable_key} onChange={e => setGatewayForm({ ...gatewayForm, publishable_key: e.target.value })} placeholder={gateway?.publishable_key_masked ?? 'pk_test_…'} /></label>
            <label>Secret key<input autoComplete="new-password" type="password" value={gatewayForm.secret_key} onChange={e => setGatewayForm({ ...gatewayForm, secret_key: e.target.value })} placeholder="sk_test_…" /></label>
            <label>Webhook signing secret<input autoComplete="new-password" type="password" value={gatewayForm.webhook_secret} onChange={e => setGatewayForm({ ...gatewayForm, webhook_secret: e.target.value })} placeholder="whsec_…" /></label>
            <div className="pkg-modal-actions">
              <button type="button" className="pkg-secondary" onClick={() => setShowGatewayForm(false)}>Cancel</button>
              <button className="pkg-primary" disabled={savingGateway}>{savingGateway ? 'Saving…' : 'Save encrypted keys'}</button>
            </div>
          </form>
        </div>
      )}
    </main>
  )
}