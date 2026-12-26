import { useEffect, useMemo, useState } from 'react'
import { LayoutDashboard, ClipboardList, Truck, Users, Wallet, Settings, Search, Bell, Plus, ChevronDown, ArrowUpRight, Clock3, CheckCircle2, AlertCircle, FileText, Menu } from 'lucide-react'
import StatCard from './components/StatCard'
import RequestModal from './components/RequestModal'
import { initialRequests, suppliers } from './data/demo'
import type { PurchaseRequest, RequestStatus } from './types'

type Page = 'Overview'|'Purchase requests'|'Suppliers'|'Budgets'|'Purchase orders'
const nav: {name:Page; icon:typeof LayoutDashboard}[] = [
  {name:'Overview',icon:LayoutDashboard},{name:'Purchase requests',icon:ClipboardList},{name:'Suppliers',icon:Users},{name:'Budgets',icon:Wallet},{name:'Purchase orders',icon:Truck}
]
const money=(n:number)=>new Intl.NumberFormat('fr-MA',{style:'currency',currency:'MAD',maximumFractionDigits:0}).format(n)
function App(){
  const [page,setPage]=useState<Page>('Overview')
  const [requests,setRequests]=useState<PurchaseRequest[]>(()=>{try{return JSON.parse(localStorage.getItem('pf-requests')||'null')||initialRequests}catch{return initialRequests}})
  const [query,setQuery]=useState(''); const [filter,setFilter]=useState('All statuses'); const [modal,setModal]=useState(false); const [mobile,setMobile]=useState(false)
  useEffect(()=>{localStorage.setItem('pf-requests',JSON.stringify(requests))},[requests])
  const pending=requests.filter(r=>r.status==='Pending approval').length
  const total=requests.reduce((s,r)=>s+r.amount,0)
  const filtered=useMemo(()=>requests.filter(r=>(filter==='All statuses'||r.status===filter)&&`${r.id} ${r.title} ${r.department}`.toLowerCase().includes(query.toLowerCase())),[requests,filter,query])
  const create=(r:PurchaseRequest)=>setRequests(p=>[r,...p])
  const update=(id:string,status:RequestStatus)=>setRequests(p=>p.map(r=>r.id===id?{...r,status}:r))
  return <div className="app-shell">
    <aside className={`sidebar ${mobile?'open':''}`}><div className="brand"><div className="brand-mark">P</div><div><b>procureflow</b><small>ENTERPRISE</small></div></div>
      <div className="org-switch"><div className="org-avatar">AC</div><div><b>Atlas Corporation</b><small>Workspace</small></div><ChevronDown size={15}/></div>
      <span className="nav-label">WORKSPACE</span><nav>{nav.map(item=><button key={item.name} className={`nav-item ${page===item.name?'active':''}`} onClick={()=>{setPage(item.name);setMobile(false)}}><item.icon size={18}/><span>{item.name}</span>{item.name==='Purchase requests'&&<em>{pending}</em>}</button>)}</nav>
      <span className="nav-label tools-label">MANAGEMENT</span><button className="nav-item"><FileText size={18}/><span>Reports</span></button><button className="nav-item"><Settings size={18}/><span>Settings</span></button>
      <div className="sidebar-bottom"><div className="help-card"><b>Need a hand?</b><p>Visit the workspace guide for tips.</p><a>Open help center ↗</a></div><div className="profile"><div className="profile-avatar">YC</div><div><b>Yahya Charih</b><small>Administrator</small></div><MoreIcon/></div></div>
    </aside>
    <main className="main">
      <header className="topbar"><button className="mobile-menu" onClick={()=>setMobile(!mobile)}><Menu/></button><div className="breadcrumbs">Workspace <span>/</span> <b>{page}</b></div><div className="top-actions"><button className="icon-btn"><Search size={18}/></button><button className="icon-btn notification"><Bell size={18}/><i/></button><div className="top-avatar">YC</div></div></header>
      <div className="content">
        <div className="page-heading"><div><div className="eyebrow">WEDNESDAY, DECEMBER 9, 2026</div><h1>{page==='Overview'?'Good morning, Yahya':page}</h1><p>{page==='Overview'?'Here is what is happening across your procurement workspace.':'Manage and monitor your organization’s procurement operations.'}</p></div>{page==='Purchase requests'&&<button className="btn primary" onClick={()=>setModal(true)}><Plus size={17}/> New request</button>}</div>
        {page==='Overview'&&<>
          <div className="stats"><StatCard label="Total requests" value={String(requests.length)} hint="+12% vs last month" accent="blue"/><StatCard label="Awaiting approval" value={String(pending)} hint="Needs your attention" accent="orange"/><StatCard label="Total requested value" value={money(total)} hint="Across all requests" accent="purple"/><StatCard label="Active suppliers" value={String(suppliers.filter(s=>s.status==='Active').length)} hint="Verified suppliers" accent="green"/></div>
          <div className="overview-grid"><section className="panel request-panel"><div className="panel-head"><div><h2>Recent purchase requests</h2><p>Latest activity across your organization</p></div><button className="text-btn" onClick={()=>setPage('Purchase requests')}>View all <ArrowUpRight size={15}/></button></div><RequestTable rows={requests.slice(0,4)} onUpdate={update}/></section>
          <section className="panel attention"><div className="panel-head"><div><h2>Needs attention</h2><p>Items requiring action</p></div><span className="count-pill">{pending}</span></div>{pending?requests.filter(r=>r.status==='Pending approval').slice(0,3).map(r=><div className="attention-item" key={r.id}><div className="attention-icon"><Clock3 size={17}/></div><div><b>{r.title}</b><small>{r.id} · {money(r.amount)}</small></div><span className="tiny-arrow">↗</span></div>):<div className="empty-small">You're all caught up.</div>}<div className="attention-foot"><AlertCircle size={15}/> Review pending requests to keep procurement moving.</div></section></div>
          <section className="panel supplier-panel"><div className="panel-head"><div><h2>Supplier directory</h2><p>Your registered procurement partners</p></div><button className="text-btn" onClick={()=>setPage('Suppliers')}>View suppliers <ArrowUpRight size={15}/></button></div><SupplierRows/></section>
        </>}
        {page==='Purchase requests'&&<section className="panel"><div className="toolbar"><div className="searchbox"><Search size={17}/><input placeholder="Search requests..." value={query} onChange={e=>setQuery(e.target.value)}/></div><select value={filter} onChange={e=>setFilter(e.target.value)}><option>All statuses</option>{['Draft','Pending approval','Approved','Rejected','In procurement'].map(x=><option key={x}>{x}</option>)}</select></div><RequestTable rows={filtered} onUpdate={update}/>{filtered.length===0&&<div className="empty">No requests match your search.</div>}</section>}
        {page==='Suppliers'&&<section className="panel"><div className="panel-head"><div><h2>Registered suppliers</h2><p>Supplier records in this demo workspace</p></div><span className="count-pill">{suppliers.length} suppliers</span></div><SupplierRows detailed/></section>}
        {page==='Budgets'&&<section className="panel placeholder"><Wallet size={30}/><h2>Budget management</h2><p>Budget allocations, reservations and committed spend are planned for the next implementation milestone.</p><span className="status-chip draft">Planned module</span></section>}
        {page==='Purchase orders'&&<section className="panel placeholder"><Truck size={30}/><h2>Purchase orders</h2><p>Purchase order creation and delivery tracking are planned for the next implementation milestone.</p><span className="status-chip draft">Planned module</span></section>}
        <footer>© 2026 ProcureFlow Enterprise <span>Demo workspace · Data stored in this browser</span></footer>
      </div>
    </main>
    {modal&&<RequestModal onClose={()=>setModal(false)} onCreate={create}/>}
  </div>
}
function MoreIcon(){return <span className="more">···</span>}
function RequestTable({rows,onUpdate}:{rows:PurchaseRequest[];onUpdate:(id:string,s:RequestStatus)=>void}){
 return <div className="table-wrap"><table><thead><tr><th>REQUEST</th><th>REQUESTER</th><th>AMOUNT</th><th>STATUS</th><th>DATE</th><th></th></tr></thead><tbody>{rows.map(r=><tr key={r.id}><td><b>{r.title}</b><small>{r.id} · {r.department}</small></td><td>{r.requester}</td><td className="amount">{money(r.amount)}</td><td><span className={`status-chip ${r.status.toLowerCase().replaceAll(' ','-')}`}>{r.status}</span></td><td>{r.createdAt}</td><td><select className="row-action" aria-label={`Change status for ${r.id}`} value={r.status} onChange={e=>onUpdate(r.id,e.target.value as RequestStatus)}><option>Draft</option><option>Pending approval</option><option>Approved</option><option>Rejected</option><option>In procurement</option></select></td></tr>)}</tbody></table></div>
}
function SupplierRows({detailed=false}:{detailed?:boolean}){return <div className="supplier-list">{suppliers.map((s,i)=><div className="supplier-row" key={s.id}><div className={`supplier-logo logo-${i}`}>{s.name.split(' ').map(x=>x[0]).slice(0,2).join('')}</div><div className="supplier-info"><b>{s.name}</b><small>{s.category}{detailed?` · ${s.email}`:''}</small></div><span className={`supplier-status ${s.status==='Active'?'active-status':'review-status'}`}>{s.status}</span><span className="supplier-id">{s.id}</span></div>)}</div>}
export default App
