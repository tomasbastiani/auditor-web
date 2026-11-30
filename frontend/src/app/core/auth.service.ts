import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, firstValueFrom, tap } from 'rxjs';
import { Agency, User } from './models';

const TOKEN_KEY = 'auditor_token';

interface AuthResponse {
  token: string;
  user: User;
}

@Injectable({ providedIn: 'root' })
export class AuthService {
  private http = inject(HttpClient);
  private router = inject(Router);

  readonly user = signal<User | null>(null);
  readonly isLoggedIn = computed(() => this.user() !== null);
  readonly isOwner = computed(() => this.user()?.role === 'owner');
  readonly agency = computed(() => this.user()?.agency ?? null);

  get token(): string | null {
    try {
      return localStorage.getItem(TOKEN_KEY);
    } catch {
      return null;
    }
  }

  private setToken(token: string | null): void {
    try {
      if (token) localStorage.setItem(TOKEN_KEY, token);
      else localStorage.removeItem(TOKEN_KEY);
    } catch {
      // sin almacenamiento disponible
    }
  }

  login(email: string, password: string): Observable<AuthResponse> {
    return this.http.post<AuthResponse>('/api/v1/auth/login', { email, password }).pipe(
      tap((r) => {
        this.setToken(r.token);
        this.user.set(r.user);
      }),
    );
  }

  register(data: { agency_name: string; name: string; email: string; password: string; password_confirmation: string }): Observable<AuthResponse> {
    return this.http.post<AuthResponse>('/api/v1/auth/register', data).pipe(
      tap((r) => {
        this.setToken(r.token);
        this.user.set(r.user);
      }),
    );
  }

  /** Carga el usuario si hay token guardado. Devuelve true si la sesión es válida. */
  async restore(): Promise<boolean> {
    if (this.user()) return true;
    if (!this.token) return false;
    try {
      const r = await firstValueFrom(this.http.get<{ data: User }>('/api/v1/auth/me'));
      this.user.set(r.data);
      return true;
    } catch {
      this.clear();
      return false;
    }
  }

  updateAgency(agency: Agency): void {
    const u = this.user();
    if (u) this.user.set({ ...u, agency });
  }

  logout(): void {
    if (this.token) {
      this.http.post('/api/v1/auth/logout', {}).subscribe({ error: () => undefined });
    }
    this.clear();
    this.router.navigate(['/login']);
  }

  /** Sesión vencida: limpia y vuelve al login. */
  expire(): void {
    this.clear();
    this.router.navigate(['/login'], { queryParams: { vencida: 1 } });
  }

  private clear(): void {
    this.setToken(null);
    this.user.set(null);
  }
}
