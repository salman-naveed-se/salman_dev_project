import { HttpInterceptorFn } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { ApiService } from './api.service';
import { LoginResponse, User } from './models';

const STORAGE_KEY = 'covertype.session';

/** Holds the logged-in user and bearer token (kept in localStorage across reloads). */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly api = inject(ApiService);
  private readonly session = signal<{ token: string; user: User } | null>(AuthService.restore());

  readonly user = computed(() => this.session()?.user ?? null);
  readonly token = computed(() => this.session()?.token ?? null);
  readonly loggedIn = computed(() => this.session() !== null);

  login(email: string, password: string): Observable<LoginResponse> {
    return this.api.login({ email, password }).pipe(tap(res => this.store({ token: res.token, user: res.user })));
  }

  logout(): void {
    if (this.token()) this.api.logout().subscribe({ error: () => undefined });
    this.store(null);
  }

  /** Called when the API answers 401: the token expired or was revoked. */
  clear(): void {
    this.store(null);
  }

  private store(value: { token: string; user: User } | null): void {
    this.session.set(value);
    if (value) localStorage.setItem(STORAGE_KEY, JSON.stringify(value));
    else localStorage.removeItem(STORAGE_KEY);
  }

  private static restore(): { token: string; user: User } | null {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      return raw ? (JSON.parse(raw) as { token: string; user: User }) : null;
    } catch {
      return null;
    }
  }
}

/** Adds "Authorization: Bearer <token>" to every API call while logged in. */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const token = inject(AuthService).token();
  return next(token ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } }) : req);
};

/** Route guard: pages that need an account redirect to /login. */
export const authGuard: CanActivateFn = (_route, state) => {
  const auth = inject(AuthService);
  return auth.loggedIn() ? true : inject(Router).createUrlTree(['/login'], { queryParams: { next: state.url } });
};
