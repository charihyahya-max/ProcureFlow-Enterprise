import type { PurchaseRequest, Supplier } from '../types'

export const initialRequests: PurchaseRequest[] = [
  { id:'PR-2026-000124', title:'Developer laptops (3 units)', department:'Technology', requester:'Yahya Charih', amount:28500, currency:'MAD', status:'Pending approval', createdAt:'2026-12-08', priority:'High' },
  { id:'PR-2026-000123', title:'Office workstation monitors', department:'Operations', requester:'Sara Amrani', amount:8400, currency:'MAD', status:'Approved', createdAt:'2026-12-07', priority:'Normal' },
  { id:'PR-2026-000122', title:'Annual design software licenses', department:'Marketing', requester:'Omar Idrissi', amount:12600, currency:'MAD', status:'In procurement', createdAt:'2026-12-05', priority:'Normal' },
  { id:'PR-2026-000121', title:'Meeting room equipment', department:'Operations', requester:'Nadia Bennis', amount:5600, currency:'MAD', status:'Rejected', createdAt:'2026-12-03', priority:'Low' },
]
export const suppliers: Supplier[] = [
  { id:'SUP-001', name:'Atlas Digital Solutions', category:'IT Equipment', email:'sales@atlas-digital.example', status:'Active' },
  { id:'SUP-002', name:'Maghreb Office Systems', category:'Office Supplies', email:'contact@maghreb-office.example', status:'Active' },
  { id:'SUP-003', name:'Northstar Software', category:'Software', email:'hello@northstar.example', status:'Under review' },
]
