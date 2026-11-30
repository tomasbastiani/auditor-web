import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, throwError } from 'rxjs';
import { AuthService } from './auth.service';

export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(AuthService);
  const token = auth.token;
  const isApi = req.url.startsWith('/api/');
  const isPublic = req.url.startsWith('/api/v1/public/');
  const authReq =
    isApi && token && !isPublic
      ? req.clone({ setHeaders: { Authorization: `Bearer ${token}`, Accept: 'application/json' } })
      : req.clone({ setHeaders: { Accept: 'application/json' } });

  return next(authReq).pipe(
    catchError((err: HttpErrorResponse) => {
      const isLogin = req.url.includes('/auth/login');
      if (err.status === 401 && isApi && !isPublic && !isLogin && token) {
        auth.expire();
      }
      return throwError(() => err);
    }),
  );
};
