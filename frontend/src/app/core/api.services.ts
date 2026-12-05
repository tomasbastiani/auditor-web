import { HttpClient, HttpParams, HttpResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { Agency, AuditSummary, Comparison, Dashboard, FindingStatus, FindingType, Paginated, Prospect, ReportData, ReportMeta, Screenshot, SiteDetail, SiteSummary, User } from './models';

function params(obj: Record<string, string | number | null | undefined>): HttpParams {
  let p = new HttpParams();
  for (const [k, v] of Object.entries(obj)) if (v !== null && v !== undefined && v !== '') p = p.set(k, String(v));
  return p;
}

@Injectable({ providedIn: 'root' })
export class ProspectsService {
  private http = inject(HttpClient);
  private base = '/api/v1/prospects';

  list(q: { page?: number; per_page?: number; search?: string; status?: string } = {}): Observable<Paginated<Prospect>> {
    return this.http.get<Paginated<Prospect>>(this.base, { params: params(q) });
  }
  get(id: number): Observable<Prospect> {
    return this.http.get<Prospect>(`${this.base}/${id}`);
  }
  create(data: Partial<Prospect>): Observable<Prospect> {
    return this.http.post<Prospect>(this.base, data);
  }
  update(id: number, data: Partial<Prospect>): Observable<Prospect> {
    return this.http.put<Prospect>(`${this.base}/${id}`, data);
  }
  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${this.base}/${id}`);
  }
}

@Injectable({ providedIn: 'root' })
export class SitesService {
  private http = inject(HttpClient);
  private base = '/api/v1/sites';

  list(q: { page?: number; per_page?: number; search?: string; prospect_id?: number } = {}): Observable<Paginated<SiteSummary>> {
    return this.http.get<Paginated<SiteSummary>>(this.base, { params: params(q) });
  }
  get(id: number): Observable<SiteDetail> {
    return this.http.get<SiteDetail>(`${this.base}/${id}`);
  }
  create(data: { url: string; label?: string | null; prospect_id?: number | null }): Observable<SiteSummary> {
    return this.http.post<SiteSummary>(this.base, data);
  }
  update(id: number, data: { url?: string; label?: string | null; prospect_id?: number | null }): Observable<SiteSummary> {
    return this.http.put<SiteSummary>(`${this.base}/${id}`, data);
  }
  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${this.base}/${id}`);
  }
  audit(id: number): Observable<AuditDetail> {
    return this.http.post<AuditDetail>(`${this.base}/${id}/audits`, {});
  }
}

export interface AuditDetail extends AuditSummary {
  screenshots: Screenshot[];
  started_at: string | null;
  duration_ms: number | null;
  report?: ReportData | null;
}

@Injectable({ providedIn: 'root' })
export class AuditsService {
  private http = inject(HttpClient);
  private base = '/api/v1/audits';

  list(q: { page?: number; per_page?: number; site_id?: number; status?: string; from?: string; to?: string } = {}): Observable<Paginated<AuditSummary>> {
    return this.http.get<Paginated<AuditSummary>>(this.base, { params: params(q) });
  }
  create(url: string, prospectId?: number | null): Observable<AuditDetail> {
    return this.http.post<AuditDetail>(this.base, { url, prospect_id: prospectId ?? null });
  }
  get(id: number): Observable<AuditDetail> {
    return this.http.get<AuditDetail>(`${this.base}/${id}`);
  }
  retry(id: number): Observable<AuditDetail> {
    return this.http.post<AuditDetail>(`${this.base}/${id}/retry`, {});
  }
  compare(id: number, otherId: number): Observable<Comparison> {
    return this.http.get<Comparison>(`${this.base}/${id}/compare/${otherId}`);
  }
}

export interface ShareOptions {
  expires_at?: string | null;
  show_costs?: boolean;
  regenerate?: boolean;
}

/** PDF y link público de un informe. */
@Injectable({ providedIn: 'root' })
export class ReportsService {
  private http = inject(HttpClient);
  private base = '/api/v1/audits';

  generatePdf(auditId: number): Observable<ReportMeta> {
    return this.http.post<ReportMeta>(`${this.base}/${auditId}/report/pdf`, {});
  }
  downloadPdf(auditId: number): Observable<HttpResponse<Blob>> {
    return this.http.get(`${this.base}/${auditId}/report/pdf`, { responseType: 'blob', observe: 'response' });
  }
  share(auditId: number, options: ShareOptions): Observable<ReportMeta> {
    return this.http.post<ReportMeta>(`${this.base}/${auditId}/share`, options);
  }
  revoke(auditId: number): Observable<ReportMeta> {
    return this.http.delete<ReportMeta>(`${this.base}/${auditId}/share`);
  }
  /** Informe compartido (sin sesión). */
  publicReport(token: string): Observable<ReportData> {
    return this.http.get<ReportData>(`/api/v1/public/reports/${encodeURIComponent(token)}`);
  }
}

export interface FindingUpdate {
  title?: string;
  business_explanation?: string;
  fix_suggestion?: string | null;
  hours_min?: number;
  hours_max?: number;
  status?: FindingStatus;
}

@Injectable({ providedIn: 'root' })
export class FindingsService {
  private http = inject(HttpClient);

  /** Devuelve la auditoría con el informe ya recalculado. */
  update(id: number, data: FindingUpdate): Observable<AuditDetail> {
    return this.http.patch<AuditDetail>(`/api/v1/findings/${id}`, data);
  }
}

export type AgencyUpdate = Partial<Pick<Agency, 'name' | 'primary_color' | 'contact_email' | 'contact_phone' | 'website' | 'timezone' | 'currency' | 'hourly_rate' | 'weekly_capacity_hours'>>;

@Injectable({ providedIn: 'root' })
export class AgencyService {
  private http = inject(HttpClient);
  private base = '/api/v1/agency';

  get(): Observable<Agency> {
    return this.http.get<Agency>(this.base);
  }
  update(data: AgencyUpdate): Observable<Agency> {
    return this.http.put<Agency>(this.base, data);
  }
  uploadLogo(file: File): Observable<Agency> {
    const body = new FormData();
    body.append('logo', file);
    return this.http.post<Agency>(`${this.base}/logo`, body);
  }
  deleteLogo(): Observable<Agency> {
    return this.http.delete<Agency>(`${this.base}/logo`);
  }
}

@Injectable({ providedIn: 'root' })
export class UsersService {
  private http = inject(HttpClient);
  private base = '/api/v1/users';

  list(): Observable<{ data: User[] }> {
    return this.http.get<{ data: User[] }>(this.base);
  }
  create(data: { name: string; email: string; password: string }): Observable<User> {
    return this.http.post<User>(this.base, data);
  }
  update(id: number, data: { name?: string; email?: string; password?: string | null; is_active?: boolean }): Observable<User> {
    return this.http.put<User>(`${this.base}/${id}`, data);
  }
  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${this.base}/${id}`);
  }
}

@Injectable({ providedIn: 'root' })
export class FindingTypesService {
  private http = inject(HttpClient);
  private base = '/api/v1/finding-types';

  list(dimension?: string): Observable<{ data: FindingType[] }> {
    return this.http.get<{ data: FindingType[] }>(this.base, { params: params({ dimension }) });
  }
  update(id: number, data: Partial<FindingType>): Observable<FindingType> {
    return this.http.put<FindingType>(`${this.base}/${id}`, data);
  }
}

@Injectable({ providedIn: 'root' })
export class DashboardService {
  private http = inject(HttpClient);

  get(): Observable<Dashboard> {
    return this.http.get<Dashboard>('/api/v1/dashboard');
  }
}
