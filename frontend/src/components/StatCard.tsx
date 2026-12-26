type Props = { label: string; value: string; hint: string; accent?: string }
export default function StatCard({label,value,hint,accent='blue'}:Props) {
  return <div className="stat-card"><div className="stat-top"><span>{label}</span><span className={`dot ${accent}`} /></div><strong>{value}</strong><small>{hint}</small></div>
}
