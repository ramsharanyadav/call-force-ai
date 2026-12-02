import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import AgentsPage from './AgentsPage'
import OrganizationsPage from './OrganizationsPage'
import './App.css'
type User={id:number;name:string;email:string;roles:string[];permissions:string[]}
type Section='organizations'|'agents'
const api=import.meta.env.VITE_API_URL??'http://localhost:8000/api'
export default function App(){
 const [user,setUser]=useState<User|null>(null),[email,setEmail]=useState(''),[password,setPassword]=useState(''),[error,setError]=useState(''),[loading,setLoading]=useState(false),[section,setSection]=useState<Section>('organizations')
 async function load(token:string){const r=await fetch(api+'/auth/me',{headers:{Accept:'application/json',Authorization:'Bearer '+token}});if(!r.ok){sessionStorage.removeItem('callforce_token');return}const p=await r.json();setUser(p.data)}
 useEffect(()=>{const t=sessionStorage.getItem('callforce_token');if(t)void load(t)},[])
 async function submit(e:FormEvent){e.preventDefault();setLoading(true);setError('');try{const r=await fetch(api+'/auth/login',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json'},body:JSON.stringify({email,password,device_name:'Call Force Admin SPA'})});const p=await r.json();if(!r.ok)throw new Error(p.message??'Could not sign in');sessionStorage.setItem('callforce_token',p.token);setUser(p.user.data??p.user)}catch(ex){setError(ex instanceof Error?ex.message:'Could not connect to API')}finally{setLoading(false)}}
 async function logout(){const t=sessionStorage.getItem('callforce_token');if(t)await fetch(api+'/auth/logout',{method:'POST',headers:{Accept:'application/json',Authorization:'Bearer '+t}});sessionStorage.removeItem('callforce_token');setUser(null)}
 if(user){const token=sessionStorage.getItem('callforce_token')??'';return section==='agents'?<AgentsPage token={token} permissions={user.permissions} onOrganizations={()=>setSection('organizations')} onSignOut={logout}/>:<OrganizationsPage token={token} permissions={user.permissions} onAgents={()=>setSection('agents')} onSignOut={logout}/>}
 return <main className="layout"><aside><b>CALL FORCE <i>AI</i></b><div><small>PLATFORM ADMINISTRATION</small><h1>Every call.<br/>Under control.</h1><p>Manage organizations, agents, and platform operations from one secure workspace.</p></div><footer>Call Force AI · Internal console</footer></aside><section className="form"><form onSubmit={submit}><small>WELCOME BACK</small><h2>Sign in to your account</h2><p>Use your administrator credentials to continue.</p><label>Email address<input type="email" autoComplete="username" value={email} onChange={e=>setEmail(e.target.value)} required/></label><label>Password<input type="password" autoComplete="current-password" value={password} onChange={e=>setPassword(e.target.value)} required/></label>{error&&<output>{error}</output>}<button disabled={loading}>{loading?'Signing in...':'Sign in'}</button><footer>Secure token authentication · Access is role based</footer></form></section></main>
}
