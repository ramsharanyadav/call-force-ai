import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import AgentsPage from './AgentsPage'
import OrganizationsPage from './OrganizationsPage'
import PackagesPage from './PackagesPage'
import FinancePage from './FinancePage'
import DashboardPage from './DashboardPage'
import CampaignsPage from './CampaignsPage'
import AdminUsersPage from './AdminUsersPage'
import './App.css'
type User={id:number;name:string;email:string;roles:string[];permissions:string[]}
type Section='organizations'|'agents'|'packages'|'finance'|'dashboard'|'campaigns'|'adminUsers'
const api=import.meta.env.VITE_API_URL??'http://localhost:8000/api'
const isPaymentReturn=()=>/^\/payments\/(success|cancel)$/.test(window.location.pathname)
export default function App(){
 const [user,setUser]=useState<User|null>(null),[email,setEmail]=useState(''),[password,setPassword]=useState(''),[error,setError]=useState(''),[loading,setLoading]=useState(false),[section,setSection]=useState<Section>(isPaymentReturn()?'packages':'dashboard')
 function homeSection(nextUser:User):Section{return isPaymentReturn()?'packages':nextUser.permissions.includes('dashboard.view')?'dashboard':'organizations'}
 useEffect(()=>{
  const token=sessionStorage.getItem('callforce_token')
  if(!token)return
  let active=true
  void fetch(api+'/auth/me',{headers:{Accept:'application/json',Authorization:'Bearer '+token}})
   .then(async response=>{
    if(!response.ok){sessionStorage.removeItem('callforce_token');return null}
    return response.json()
   })
   .then(payload=>{
    if(!active||!payload)return
    setUser(payload.data)
    setSection(homeSection(payload.data))
   })
   .catch(error=>{
    if(active)setError(error instanceof Error?error.message:'Could not connect to API')
   })
  return ()=>{active=false}
 },[])
 async function submit(e:FormEvent){e.preventDefault();setLoading(true);setError('');try{const r=await fetch(api+'/auth/login',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json'},body:JSON.stringify({email,password,device_name:'Call Force Admin SPA'})});const p=await r.json();if(!r.ok)throw new Error(p.message??'Could not sign in');sessionStorage.setItem('callforce_token',p.token);const loggedInUser=p.user.data??p.user;setUser(loggedInUser);setSection(homeSection(loggedInUser))}catch(ex){setError(ex instanceof Error?ex.message:'Could not connect to API')}finally{setLoading(false)}}
 async function logout(){const t=sessionStorage.getItem('callforce_token');if(t)await fetch(api+'/auth/logout',{method:'POST',headers:{Accept:'application/json',Authorization:'Bearer '+t}});sessionStorage.removeItem('callforce_token');setUser(null)}
 if(user){const token=sessionStorage.getItem('callforce_token')??'';const onAdmins=()=>setSection('adminUsers');if(section==='adminUsers'&&user.permissions.includes('admins.manage'))return <AdminUsersPage token={token} permissions={user.permissions} onOrganizations={()=>setSection('organizations')} onAgents={()=>setSection('agents')} onPackages={()=>setSection('packages')} onFinance={()=>setSection('finance')} onDashboard={()=>setSection('dashboard')} onCampaigns={()=>setSection('campaigns')} onSignOut={logout}/>;if(section==='campaigns'&&user.permissions.includes('campaigns.manage'))return <CampaignsPage token={token} permissions={user.permissions} onOrganizations={()=>setSection('organizations')} onAgents={()=>setSection('agents')} onPackages={()=>setSection('packages')} onFinance={()=>setSection('finance')} onDashboard={()=>setSection('dashboard')} onAdmins={onAdmins} onSignOut={logout}/>;if(section==='dashboard'&&user.permissions.includes('dashboard.view'))return <DashboardPage token={token} permissions={user.permissions} onOrganizations={()=>setSection('organizations')} onAgents={()=>setSection('agents')} onPackages={()=>setSection('packages')} onFinance={()=>setSection('finance')} onCampaigns={()=>setSection('campaigns')} onAdmins={onAdmins} onSignOut={logout}/>;if(section==='finance')return <FinancePage token={token} permissions={user.permissions} onOrganizations={()=>setSection('organizations')} onAgents={()=>setSection('agents')} onPackages={()=>setSection('packages')} onCampaigns={()=>setSection('campaigns')} onDashboard={()=>setSection('dashboard')} onAdmins={onAdmins} onSignOut={logout}/>;if(section==='agents')return <AgentsPage token={token} permissions={user.permissions} onOrganizations={()=>setSection('organizations')} onPackages={()=>setSection('packages')} onFinance={()=>setSection('finance')} onDashboard={()=>setSection('dashboard')} onCampaigns={()=>setSection('campaigns')} onAdmins={onAdmins} onSignOut={logout}/>;if(section==='packages')return <PackagesPage token={token} permissions={user.permissions} onOrganizations={()=>setSection('organizations')} onAgents={()=>setSection('agents')} onFinance={()=>setSection('finance')} onDashboard={()=>setSection('dashboard')} onCampaigns={()=>setSection('campaigns')} onAdmins={onAdmins} onSignOut={logout}/>;return <OrganizationsPage token={token} permissions={user.permissions} onAgents={()=>setSection('agents')} onPackages={()=>setSection('packages')} onFinance={()=>setSection('finance')} onDashboard={()=>setSection('dashboard')} onCampaigns={()=>setSection('campaigns')} onAdmins={onAdmins} onSignOut={logout}/>}
 return <main className="layout"><aside><b>CALL FORCE <i>AI</i></b><div><small>PLATFORM ADMINISTRATION</small><h1>Every call.<br/>Under control.</h1><p>Manage organizations, agents, and platform operations from one secure workspace.</p></div><footer>Call Force AI · Internal console</footer></aside><section className="form"><form onSubmit={submit}><small>WELCOME BACK</small><h2>Sign in to your account</h2><p>Use your administrator credentials to continue.</p><label>Email address<input type="email" autoComplete="username" value={email} onChange={e=>setEmail(e.target.value)} required/></label><label>Password<input type="password" autoComplete="current-password" value={password} onChange={e=>setPassword(e.target.value)} required/></label>{error&&<output>{error}</output>}<button disabled={loading}>{loading?'Signing in...':'Sign in'}</button><footer>Secure token authentication · Access is role based</footer></form></section></main>
}
