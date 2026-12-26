import { useState } from 'react'
import type { PurchaseRequest } from '../types'
type Props = { onClose:()=>void; onCreate:(r:PurchaseRequest)=>void }
export default function RequestModal({onClose,onCreate}:Props) {
  const [title,setTitle]=useState(''); const [department,setDepartment]=useState('Technology')
  const [amount,setAmount]=useState(''); const [priority,setPriority]=useState<PurchaseRequest['priority']>('Normal')
  const submit=(e:React.FormEvent)=>{e.preventDefault(); const n=Number(amount); if(!title.trim()||!Number.isFinite(n)||n<=0)return
    onCreate({id:`PR-2026-${String(Date.now()).slice(-6)}`,title:title.trim(),department,requester:'Yahya Charih',amount:n,currency:'MAD',status:'Draft',createdAt:new Date().toISOString().slice(0,10),priority}); onClose()
  }
  return <div className="overlay" onMouseDown={e=>{if(e.target===e.currentTarget)onClose()}}><form className="modal" onSubmit={submit}>
    <div className="modal-head"><div><span className="eyebrow">PROCUREMENT</span><h2>New purchase request</h2></div><button type="button" className="icon-btn" onClick={onClose}>×</button></div>
    <label>Request title<input required value={title} onChange={e=>setTitle(e.target.value)} placeholder="e.g. Developer laptops" /></label>
    <div className="form-grid"><label>Department<select value={department} onChange={e=>setDepartment(e.target.value)}><option>Technology</option><option>Operations</option><option>Marketing</option><option>Finance</option></select></label>
    <label>Estimated amount (MAD)<input required min="0.01" step="0.01" type="number" value={amount} onChange={e=>setAmount(e.target.value)} placeholder="0.00" /></label></div>
    <label>Priority<select value={priority} onChange={e=>setPriority(e.target.value as PurchaseRequest['priority'])}><option>Low</option><option>Normal</option><option>High</option></select></label>
    <div className="modal-actions"><button type="button" className="btn secondary" onClick={onClose}>Cancel</button><button className="btn primary">Save as draft</button></div>
  </form></div>
}
