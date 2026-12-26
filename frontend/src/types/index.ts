export type RequestStatus = 'Draft' | 'Pending approval' | 'Approved' | 'Rejected' | 'In procurement'
export type PurchaseRequest = {
  id: string
  title: string
  department: string
  requester: string
  amount: number
  currency: 'MAD'
  status: RequestStatus
  createdAt: string
  priority: 'Low' | 'Normal' | 'High'
}
export type Supplier = { id: string; name: string; category: string; email: string; status: 'Active' | 'Under review' }
