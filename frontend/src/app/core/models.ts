export type Role = 'owner' | 'member';

export interface Agency {
  id: number;
  name: string;
  slug: string;
  timezone: string;
  logo_url: string | null;
  primary_color: string;
  contact_email: string | null;
  contact_phone: string | null;
  website: string | null;
  currency: string;
  hourly_rate: number;
  weekly_capacity_hours: number;
  monthly_audit_limit: number;
}

export interface User {
  id: number;
  name: string;
  email: string;
  role: Role;
  is_active: boolean;
  created_at?: string;
  agency?: Agency;
}

export interface Paginated<T> {
  data: T[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export type ProspectStatus = 'lead' | 'contacted' | 'proposal_sent' | 'won' | 'lost';

export interface Prospect {
  id: number;
  name: string;
  company: string | null;
  email: string | null;
  phone: string | null;
  notes: string | null;
  status: ProspectStatus;
  sites?: SiteSummary[];
  sites_count?: number;
  created_at?: string;
}

export interface Scores {
  overall?: number | null;
  performance?: number | null;
  seo?: number | null;
  accessibility?: number | null;
  security?: number | null;
  ux?: number | null;
  content?: number | null;
}

export interface SiteSummary {
  id: number;
  domain: string;
  start_url: string;
  label: string | null;
  prospect_id: number | null;
  prospect?: { id: number; name: string; company: string | null } | null;
  last_score?: number | null;
  last_audit_at?: string | null;
  last_audit_id?: number | null;
  trend?: 'up' | 'down' | 'same' | null;
  audits_count?: number;
}

export interface SiteDetail extends SiteSummary {
  history: AuditSummary[];
}

export type AuditStatus = 'queued' | 'running' | 'completed' | 'failed';

export interface AuditSummary {
  id: number;
  site_id: number;
  url: string;
  domain?: string;
  status: AuditStatus;
  progress_step: string | null;
  error_message: string | null;
  scores: Scores | null;
  created_at: string;
  finished_at: string | null;
}

export interface Screenshot {
  device: 'desktop' | 'mobile';
  width: number;
  height: number;
  url: string;
}

export type Severity = 'critical' | 'high' | 'medium' | 'low';
export type FindingStatus = 'open' | 'accepted' | 'dismissed';

export interface Finding {
  id: number;
  dimension: string;
  code: string;
  title: string;
  business_explanation: string;
  technical_detail: string | null;
  fix_suggestion: string | null;
  severity: Severity;
  impact: number;
  effort: number;
  hours_min: number;
  hours_max: number;
  cost_min?: number | null;
  cost_max?: number | null;
  priority_score: number;
  priority_rank: number | null;
  source: 'rule' | 'lighthouse' | 'ai';
  is_suggestion: boolean;
  evidence: Record<string, unknown> | null;
  status: FindingStatus;
  edited?: boolean;
  /** Título y explicación redactados por la IA (y no editados después) */
  ai_written?: boolean;
}

export interface RoadmapWeek {
  week: number;
  label: string;
  hours: number;
  items: { finding_id: number; title: string; hours_max: number; priority_rank: number | null }[];
}

export interface Tech {
  name: string;
  category: string;
  confidence: number;
  evidence: string;
  version?: string | null;
}

export interface ComparisonItem {
  code: string;
  title: string;
  dimension: string;
  severity: Severity;
}

export interface Comparison {
  base: AuditSummary;
  other: AuditSummary;
  score_diff: Record<string, number | null>;
  resolved: ComparisonItem[];
  new: ComparisonItem[];
  persistent: ComparisonItem[];
}

export interface AiInfo {
  driver: string | null;
  used: boolean;
  summary_by_ai: boolean;
  ux_justification: string | null;
  content_justification: string | null;
  reorder: { finding_id: number; delta: number; reason: string }[];
  model?: string | null;
  tokens_in?: number;
  tokens_out?: number;
  cost_usd?: number;
  fallbacks?: number;
}

/** Estado del PDF y del link público (solo en la vista interna). */
export interface ReportMeta {
  pdf_status: 'pending' | 'ready' | 'failed' | null;
  pdf_generated_at: string | null;
  pdf_stale: boolean;
  share_enabled: boolean;
  share_active: boolean;
  share_url: string | null;
  share_expires_at: string | null;
  show_costs: boolean;
  view_count: number;
}

export interface ReportData {
  audit: AuditSummary & {
    started_at: string | null;
    duration_ms: number | null;
    executive_summary: string | null;
    ai_driver: string | null;
    ai_meta?: Record<string, unknown> | null;
    tech_stack: Tech[];
  };
  agency: Pick<Agency, 'name' | 'logo_url' | 'primary_color' | 'contact_email' | 'contact_phone' | 'website' | 'currency'>;
  site: { id: number; domain: string; label: string | null };
  screenshots: Screenshot[];
  top_first: Finding[];
  top_table: Finding[];
  findings_by_dimension: Record<string, Finding[]>;
  roadmap: RoadmapWeek[];
  comparison: Comparison | null;
  show_costs: boolean;
  roadmap_capacity: number;
  totals: { count: number; hours_min: number; hours_max: number; cost_min: number | null; cost_max: number | null };
  ai: AiInfo;
  disclaimer: string;
  report?: ReportMeta | null;
}

export interface FindingType {
  id: number;
  code: string;
  dimension: string;
  default_title: string;
  default_business_explanation: string;
  default_fix: string;
  impact: number;
  effort: number;
  hours_min: number;
  hours_max: number;
  is_active: boolean;
}

export interface Dashboard {
  month: { used: number; limit: number };
  sites_count: number;
  audited_sites: number;
  average_overall: number | null;
  distribution: { red: number; amber: number; green: number };
  top_problems: { code: string; title: string; count: number }[];
  shared_links: { audit_id: number; domain: string; view_count: number; share_url: string; expires_at: string | null }[];
  ai_cost_month: number;
  ai_tokens_month: { in: number; out: number };
  recent_audits: AuditSummary[];
}
