import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import './AgentsPage.css'
type Agent={id:number;organization_id:number;organization?:{id:number;name:string};name:string;phone_number:string|null;status:'active'|'inactive';direction:'inbound'|'outbound';channel:'sip'|'web';voice:string|null;languages:string[];call_transfer_enabled:boolean;call_transfer_target:string|null}
type Org={id:number;name:string}
type Draft={search:string;organization_id:string;status:string;direction:string;channel:string}
type Form={organization_id:string;name:string;phone_number:string;status:'active'|'inactive';direction:'inbound'|'outbound';channel:'sip'|'web';voice:string;languages:string;call_transfer_enabled:boolean;call_transfer_target:string}
const blankDraft:Draft={search:'',organization_id:'',status:'',direction:'',channel:''}
const blankForm:Form={organization_id:'',name:'',phone_number:'',status:'active',direction:'inbound',channel:'web',voice:'',languages:'',call_transfer_enabled:false,call_transfer_target:''}
const api=import.meta.env.VITE_API_URL??'http://localhost:8000/api'
export default function AgentsPage({token,permissions,onOrganizations,onPackages,onFinance,onDashboard,onCampaigns,onAdmins,onSignOut}:{token:string;permissions:string[];onOrganizations:()=>void;onPackages:()=>void;onFinance:()=>void;onDashboard:()=>void;onCampaigns:()=>void;onAdmins:()=>void;onSignOut:()=>void}){
 const [rows,setRows]=useState<Agent[]>([]),[orgs,setOrgs]=useState<Org[]>([]),[draft,setDraft]=useState(blankDraft),[filters,setFilters]=useState(blankDraft)
 const [page,setPage]=useState(1),[lastPage,setLastPage]=useState(1),[editing,setEditing]=useState<Agent|null|false>(false),[form,setForm]=useState(blankForm),[notice,setNotice]=useState(''),[error,setError]=useState('')
 const canManage=permissions.includes('agents.manage')
 async function call(path:string,options:RequestInit={}){
  const r=await fetch(api+path,{...options,headers:{Accept:'application/json',Authorization:'Bearer '+token,...(options.body?{'Content-Type':'application/json'}:{}),...options.headers}})
  const p=r.status===204?null:await r.json();if(!r.ok)throw new Error(p?.message??'Request failed');return p
 }
 async function load(next=page,applied=filters){
  setError('');const params=new URLSearchParams({page:String(next),per_page:'20'})
  Object.entries(applied).forEach(([k,v])=>{if(v)params.set(k,v)})
  try{const p=await call('/agents?'+params);setRows(p.data);setPage(p.meta.current_page);setLastPage(p.meta.last_page)}
  catch(e){setError(e instanceof Error?e.message:'Could not load agents')}
 }
 useEffect(()=>{void load(1,blankDraft);void call('/organizations?per_page=100').then(p=>setOrgs(p.data.map((o:Org)=>({id:o.id,name:o.name})))).catch(()=>{})},[])
 function edit(agent?:Agent){setEditing(agent??null);setForm(agent?{organization_id:String(agent.organization_id),name:agent.name,phone_number:agent.phone_number??'',status:agent.status,direction:agent.direction,channel:agent.channel,voice:agent.voice??'',languages:(agent.languages??[]).join(', '),call_transfer_enabled:agent.call_transfer_enabled,call_transfer_target:agent.call_transfer_target??''}:{...blankForm,organization_id:orgs[0]?String(orgs[0].id):''})}
 async function save(e:FormEvent){e.preventDefault();try{
  const data={...form,organization_id:Number(form.organization_id),voice:form.voice||null,languages:form.languages.split(',').map(x=>x.trim()).filter(Boolean),call_transfer_target:form.call_transfer_enabled?form.call_transfer_target:null}
  await call(editing?'/agents/'+editing.id:'/agents',{method:editing?'PUT':'POST',body:JSON.stringify(data)})
  setEditing(false);setNotice(editing?'Agent updated.':'Agent created.');await load(page)
 }catch(e){setError(e instanceof Error?e.message:'Could not save agent')}}
 async function remove(agent:Agent){if(!confirm('Delete '+agent.name+'?'))return;try{await call('/agents/'+agent.id,{method:'DELETE'});setNotice('Agent deleted.');await load(page)}catch(e){setError(e instanceof Error?e.message:'Could not delete agent')}}
 return <main className="agents-shell"><header className="agents-top"><strong>CALL FORCE <i>AI</i></strong><div>{permissions.includes('dashboard.view')&&<button onClick={onDashboard}>Dashboard</button>}{permissions.includes('campaigns.manage')&&<button onClick={onCampaigns}>Campaigns</button>}<button onClick={onOrganizations}>Organizations</button>{permissions.includes('packages.manage')&&<button onClick={onPackages}>Packages & payments</button>}{permissions.includes('finance.view')&&<button onClick={onFinance}>Finance</button>}{permissions.includes('admins.manage')&&<button onClick={onAdmins}>Staff users</button>}<span>Agents</span><button onClick={onSignOut}>Sign out</button></div></header>
 <section className="agents-content"><div className="agents-heading"><div><small>PLATFORM MANAGEMENT</small><h1>Agents</h1><p>Configure voice, channels, languages, and call transfer.</p></div>{canManage&&<button className="agents-primary" onClick={()=>edit()}>Add agent</button>}</div>
 {notice&&<p className="agents-notice">{notice}<button onClick={()=>setNotice('')}>Dismiss</button></p>}{error&&<p className="agents-error" role="alert">{error}</p>}
 <form className="agents-filters" onSubmit={e=>{e.preventDefault();setFilters(draft);void load(1,draft)}}><input placeholder="Search agent" value={draft.search} onChange={e=>setDraft({...draft,search:e.target.value})}/>
 <select value={draft.organization_id} onChange={e=>setDraft({...draft,organization_id:e.target.value})}><option value="">All organizations</option>{orgs.map(o=><option key={o.id} value={o.id}>{o.name}</option>)}</select>
 <select value={draft.status} onChange={e=>setDraft({...draft,status:e.target.value})}><option value="">Any status</option><option value="active">Active</option><option value="inactive">Inactive</option></select>
 <select value={draft.direction} onChange={e=>setDraft({...draft,direction:e.target.value})}><option value="">Any direction</option><option value="inbound">Inbound</option><option value="outbound">Outbound</option></select>
 <select value={draft.channel} onChange={e=>setDraft({...draft,channel:e.target.value})}><option value="">Any channel</option><option value="sip">SIP</option><option value="web">Web</option></select><button className="agents-secondary">Apply filters</button></form>
 <div className="agents-table-wrap"><table className="agents-table"><thead><tr><th>Agent</th><th>Organization</th><th>Phone</th><th>Status</th><th>Direction</th><th>Channel</th><th>Voice / languages</th><th>Transfer</th><th>Actions</th></tr></thead><tbody>{rows.map(a=><tr key={a.id}><td><b>{a.name}</b></td><td>{a.organization?.name??'—'}</td><td>{a.phone_number||'—'}</td><td><span className={'agent-pill '+a.status}>{a.status}</span></td><td>{a.direction}</td><td>{a.channel.toUpperCase()}</td><td>{a.voice||'Default'}<small>{(a.languages??[]).join(', ')||'No languages set'}</small></td><td>{a.call_transfer_enabled?a.call_transfer_target||'Enabled':'Off'}</td><td className="agent-actions">{canManage&&<><button onClick={()=>edit(a)}>Edit</button><button className="agent-danger" onClick={()=>void remove(a)}>Delete</button></>}</td></tr>)}</tbody></table>{rows.length===0&&<p className="agents-empty">No agents match these filters.</p>}</div>
 <footer className="agents-pagination"><span>Page {page} of {lastPage}</span><div><button disabled={page<=1} onClick={()=>void load(page-1)}>Previous</button><button disabled={page>=lastPage} onClick={()=>void load(page+1)}>Next</button></div></footer>
 </section>
 {editing!==false&&<div className="agents-overlay"><form className="agents-modal" onSubmit={save}><button type="button" className="agents-close" onClick={()=>setEditing(false)}>×</button><small>AGENT CONFIGURATION</small><h2>{editing?'Edit agent':'Add agent'}</h2>
 <label>Organization<select required value={form.organization_id} onChange={e=>setForm({...form,organization_id:e.target.value})}><option value="">Select organization</option>{orgs.map(o=><option key={o.id} value={o.id}>{o.name}</option>)}</select></label>
 <label>Name<input required minLength={2} value={form.name} onChange={e=>setForm({...form,name:e.target.value})}/></label>
 <label>Phone number (E.164)<input type="tel" pattern="[+][1-9][0-9]{1,14}" placeholder="+14155550123" value={form.phone_number} onChange={e=>setForm({...form,phone_number:e.target.value})}/></label>
 <div className="agents-two"><label>Status<select value={form.status} onChange={e=>setForm({...form,status:e.target.value as Form['status']})}><option value="active">Active</option><option value="inactive">Inactive</option></select></label><label>Direction<select value={form.direction} onChange={e=>setForm({...form,direction:e.target.value as Form['direction']})}><option value="inbound">Inbound</option><option value="outbound">Outbound</option></select></label></div>
 <div className="agents-two"><label>Channel<select value={form.channel} onChange={e=>setForm({...form,channel:e.target.value as Form['channel']})}><option value="web">Web</option><option value="sip">SIP</option></select></label><label>Voice<input value={form.voice} onChange={e=>setForm({...form,voice:e.target.value})} placeholder="e.g. alloy"/></label></div>
 <label>Languages, comma separated<input value={form.languages} onChange={e=>setForm({...form,languages:e.target.value})} placeholder="English, Hindi"/></label>
 <label className="agents-check"><input type="checkbox" checked={form.call_transfer_enabled} onChange={e=>setForm({...form,call_transfer_enabled:e.target.checked})}/>Enable call transfer</label>
 {form.call_transfer_enabled&&<label>Transfer destination<input required value={form.call_transfer_target} onChange={e=>setForm({...form,call_transfer_target:e.target.value})} placeholder="+919876543210"/></label>}
 <div className="agents-modal-actions"><button type="button" className="agents-secondary" onClick={()=>setEditing(false)}>Cancel</button><button className="agents-primary">{editing?'Save changes':'Create agent'}</button></div></form></div>}
 </main>
}
