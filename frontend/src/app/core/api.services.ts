import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { AuditSummary, Comparison, Paginated, Prospect, ReportData, Screenshot, SiteDetail, SiteSummary } from './models';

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
