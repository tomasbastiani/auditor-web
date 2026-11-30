import { HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { MatSnackBar } from '@angular/material/snack-bar';

@Injectable({ providedIn: 'root' })
export class NotifyService {
  private snack = inject(MatSnackBar);

  ok(message: string): void {
    this.snack.open(message, 'Cerrar', { duration: 3500 });
  }

  error(err: unknown, fallback = 'Ocurrió un error. Probá de nuevo.'): void {
    this.snack.open(errorMessage(err, fallback), 'Cerrar', { duration: 6000, panelClass: 'snack-error' });
  }
}

/** Extrae un mensaje legible de un error HTTP de la API. */
export function errorMessage(err: unknown, fallback = 'Ocurrió un error. Probá de nuevo.'): string {
  if (err instanceof HttpErrorResponse) {
    if (err.status === 0) return 'No se pudo conectar con el servidor.';
    const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
    if (body?.errors) {
      const first = Object.values(body.errors)[0];
      if (first?.length) return first[0];
    }
    if (body?.message) return body.message;
  }
  return fallback;
}

/** Devuelve los errores de validación 422 por campo. */
export function fieldErrors(err: unknown): Record<string, string> {
  const out: Record<string, string> = {};
  if (err instanceof HttpErrorResponse && err.status === 422) {
    const errors = (err.error as { errors?: Record<string, string[]> })?.errors ?? {};
    for (const [k, v] of Object.entries(errors)) out[k] = v[0];
  }
  return out;
}
