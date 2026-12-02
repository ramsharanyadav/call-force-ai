import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import './PackagesPage.css'
type PackageRow={id:number;name:string;description:string|null;price_paise:number;credit_paise:number;validity_days:number|null;is_active:boolean}
type Org={id:number;name:string}
type Purchase={id:number;organization_id:number;organization_name:string|null;package_name:string;amount_paise:number;credit_paise:number;currency:string;status:string;gateway:string|null;paid_at:string|null;created_at:string}
type Tab='packages'|'purchases'
type Filter={search:string;is_active:string;organization_id:string;status:string;created_from:string;created_to:string}
type Form={name:string;description:string;price_paise:string;credit_paise:string;validity_days:string;is_active:boolean}
const api=import.meta.env.VITE_API_URL??'http://localhost:8000/api'
const emptyForm:Form={name:'',description:'',price_paise:'',credit_paise:'',validity_days:'',is_active:true}
const emptyFilter:Filter={search:'',is_active:'',organization_id:'',status:'',created_from:'',created_to:''}
export default function PackagesPage({token,permissions,onOrganizations,onAgents,onSignOut}:{token:string;permissions:string[];onOrganizations:()=>void;onAgents:()=>void;onSignOut:()=>void}){
 const [tab,setTab]=useState<Tab>('packages'),[packages,setPackages]=useState<PackageRow[]>([]),[purchases,setPurchases]=useState<Purchase[]>([]),[orgs,setOrgs]=useState<Org[]>([])
 const [filters,setFilters]=useState(emptyFilter),[draft,setDraft]=useState(emptyFilter),[page,setPage]=useState(1),[lastPage,setLastPage]=useState(1)
 const [editing,setEditing]=useState<PackageRow|null|false>(false),[form,setForm]=useState(emptyForm),[notice,setNotice]=useState(''),[error,setError]=useState('')
 const canManage=permissions.includes('packages.manage')
 async function request(path:string,options:RequestInit={}){
  const r=await fetch(api+path,{...options,headers:{Accept:'application/json',Authorization:'Bearer '+token,...(options.body?{'Content-Type':'application/json'}:{}),...options.headers}})
  const data=r.status===204?null:await r.json();if(!r.ok)throw new Error(data?.message??'Request failed');return data
 }
 async function loadPackages(next=page,applied=filters){
  setError('');const q=new URLSearchParams({page:String(next),per_page:'20'})
  Object.entries(applied).filter(([k])=>k==='search'||k==='is_active').forEach(([k,v])=>{if(v)q.set(k,v)})
  try{const p=await request('/packages?'+q);setPackages(p.data);setPage(p.meta.current_page);setLastPage(p.meta.last_page)}catch(e){setError(e instanceof Error?e.message:'Could not load packages')}
 }
 async function loadPurchases(next=page,applied=filters){
  setError('');const q=new URLSearchParams({page:String(next),per_page:'20'})
  Object.entries(applied).filter(([k])=>k!=='search'&&k!=='is_active').forEach(([k,v])=>{if(v)q.set(k,v)})
  try{const p=await request('/package-purchases?'+q);setPurchases(p.data);setPage(p.meta.current_page);setLastPage(p.meta.last_page)}catch(e){setError(e instanceof Error?e.message:'Could not load purchase history')}
 }
 useEffect(()=>{void loadPackages(1,emptyFilter);void request('/organizations?per_page=100').then(p=>setOrgs(p.data.map((o:Org)=>({id:o.id,name:o.name})))).catch(()=>{})},[])
 useEffect(()=>{if(tab==='purchases')void loadPurchases(1,filters)},[tab])
 const money=(paise:number)=>new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR'}).format(paise/100)
 function edit(item?:PackageRow){setEditing(item??null);setForm(item?{name:item.name,description:item.description??'',price_paise:String(item.price_paise),credit_paise:String(item.credit_paise),validity_days:item.validity_days?String(item.validity_days):'',is_active:item.is_active}:{...emptyForm})}
 async function save(e:FormEvent){e.preventDefault();const body={...form,price_paise:Number(form.price_paise),credit_paise:Number(form.credit_paise),validity_days:form.validity_days?Number(form.validity_days):null}
  try{await request(editing?'/packages/'+editing.id:'/packages',{method:editing?'PUT':'POST',body:JSON.stringify(body)});setEditing(false);setNotice(editing?'Package updated.':'Package created.');await loadPackages(page)}catch(e){setError(e instanceof Error?e.message:'Could not save package')}
 }
 async function remove(item:PackageRow){if(!confirm('Archive '+item.name+'?'))return;try{await request('/packages/'+item.id,{method:'DELETE'});setNotice('Package archived.');await loadPackages(page)}catch(e){setError(e instanceof Error?e.message:'Could not archive package')}}
 function apply(e:FormEvent){e.preventDefault();setFilters(draft);setPage(1);if(tab==='packages')void loadPackages(1,draft);else void loadPurchases(1,draft)}
 return <main className="packages-shell"><header className="packages-top"><strong>CALL FORCE <i>AI</i></strong><div><button onClick={onOrganizations}>Organizations</button><button onClick={onAgents}>Agents</button><span>Packages</span><button onClick={onSignOut}>Sign out</button></div></header>
 <section className="packages-content"><div className="packages-heading"><div><small>PLATFORM FINANCE</small><h1>Packages</h1><p>Manage wallet-credit offers and review purchase history.</p></div>{tab==='packages'&&canManage&&<button className="pkg-primary" onClick={()=>edit()}>Add package</button>}</div>
 {notice&&<p className="pkg-notice">{notice}<button onClick={()=>setNotice('')}>Dismiss</button></p>}{error&&<p className="pkg-error" role="alert">{error}</p>}
 <div className="pkg-tabs"><button className={tab==='packages'?'selected':''} onClick={()=>setTab('packages')}>Package catalog</button><button className={tab==='purchases'?'selected':''} onClick={()=>setTab('purchases')}>Purchase history</button></div>
 <form className="pkg-filters" onSubmit={apply}>{tab==='packages'?<><input placeholder="Search packages" value={draft.search} onChange={e=>setDraft({...draft,search:e.target.value})}/><select value={draft.is_active} onChange={e=>setDraft({...draft,is_active:e.target.value})}><option value="">Any availability</option><option value="1">Active</option><option value="0">Inactive</option></select></>:<><select value={draft.organization_id} onChange={e=>setDraft({...draft,organization_id:e.target.value})}><option value="">All organizations</option>{orgs.map(o=><option value={o.id} key={o.id}>{o.name}</option>)}</select><select value={draft.status} onChange={e=>setDraft({...draft,status:e.target.value})}><option value="">Any purchase status</option>{['pending','paid','failed','cancelled'].map(s=><option key={s} value={s}>{s}</option>)}</select><label>From<input type="date" value={draft.created_from} onChange={e=>setDraft({...draft,created_from:e.target.value})}/></label><label>To<input type="date" value={draft.created_to} onChange={e=>setDraft({...draft,created_to:e.target.value})}/></label></>}<button className="pkg-secondary">Apply filters</button></form>
 {tab==='packages'?<div className="pkg-table-wrap"><table className="pkg-table"><thead><tr><th>Package</th><th>Price</th><th>Wallet credit</th><th>Validity</th><th>Status</th><th>Actions</th></tr></thead><tbody>{packages.map(p=><tr key={p.id}><td><b>{p.name}</b><small>{p.description||'—'}</small></td><td>{money(p.price_paise)}</td><td>{money(p.credit_paise)}</td><td>{p.validity_days?p.validity_days+' days':'No expiry'}</td><td><span className={'pkg-pill '+(p.is_active?'active':'inactive')}>{p.is_active?'Active':'Inactive'}</span></td><td>{canManage&&<div className="pkg-actions"><button onClick={()=>edit(p)}>Edit</button><button className="pkg-danger" onClick={()=>void remove(p)}>Archive</button></div>}</td></tr>)}</tbody></table>{packages.length===0&&<p className="pkg-empty">No packages found.</p>}</div>
 :<div className="pkg-table-wrap"><table className="pkg-table"><thead><tr><th>Organization</th><th>Package</th><th>Amount</th><th>Wallet credit</th><th>Status</th><th>Gateway</th><th>Purchased</th></tr></thead><tbody>{purchases.map(p=><tr key={p.id}><td>{p.organization_name||'Organization #'+p.organization_id}</td><td><b>{p.package_name}</b></td><td>{money(p.amount_paise)}</td><td>{money(p.credit_paise)}</td><td><span className={'pkg-pill '+p.status}>{p.status}</span></td><td>{p.gateway||'—'}</td><td>{new Date(p.created_at).toLocaleDateString()}</td></tr>)}</tbody></table>{purchases.length===0&&<p className="pkg-empty">No package purchases yet.</p>}</div>}
 <footer className="pkg-pagination"><span>Page {page} of {lastPage}</span><div><button disabled={page<=1} onClick={()=>tab==='packages'?void loadPackages(page-1):void loadPurchases(page-1)}>Previous</button><button disabled={page>=lastPage} onClick={()=>tab==='packages'?void loadPackages(page+1):void loadPurchases(page+1)}>Next</button></div></footer>
 </section>
 {editing!==false&&<div className="pkg-overlay"><form className="pkg-modal" onSubmit={save}><button className="pkg-close" type="button" onClick={()=>setEditing(false)}>×</button><small>PACKAGE SETTINGS</small><h2>{editing?'Edit package':'Add package'}</h2><label>Name<input required minLength={2} value={form.name} onChange={e=>setForm({...form,name:e.target.value})}/></label><label>Description<textarea value={form.description} onChange={e=>setForm({...form,description:e.target.value})}/></label><div className="pkg-two"><label>Price (paise)<input type="number" min="1" step="1" required value={form.price_paise} onChange={e=>setForm({...form,price_paise:e.target.value})}/></label><label>Wallet credit (paise)<input type="number" min="1" step="1" required value={form.credit_paise} onChange={e=>setForm({...form,credit_paise:e.target.value})}/></label></div><label>Validity in days<input type="number" min="1" max="3650" step="1" value={form.validity_days} onChange={e=>setForm({...form,validity_days:e.target.value})} placeholder="Optional"/></label><label className="pkg-check"><input type="checkbox" checked={form.is_active} onChange={e=>setForm({...form,is_active:e.target.checked})}/>Available for purchase</label><div className="pkg-modal-actions"><button type="button" className="pkg-secondary" onClick={()=>setEditing(false)}>Cancel</button><button className="pkg-primary">{editing?'Save changes':'Create package'}</button></div></form></div>}
 </main>
}
