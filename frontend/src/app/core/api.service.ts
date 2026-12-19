import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { runtimeConfig } from './config';
import {
  CoverType, LoginResponse, Page, Prediction, PredictionInput, RecordDetail, RecordSummary, Results, Submission, User,
} from './models';

/** One method per PHP REST endpoint. */
@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);

  private url(path: string): string {
    return `${runtimeConfig.apiBaseUrl}/api/${path}`;
  }

  health(): Observable<{ status: string; php: string; version: string }> {
    return this.http.get<{ status: string; php: string; version: string }>(this.url('health'));
  }

  register(body: { name: string; email: string; password: string }): Observable<{ user: User }> {
    return this.http.post<{ user: User }>(this.url('auth/register'), body);
  }

  login(body: { email: string; password: string }): Observable<LoginResponse> {
    return this.http.post<LoginResponse>(this.url('auth/login'), body);
  }

  logout(): Observable<unknown> {
    return this.http.post(this.url('auth/logout'), {});
  }

  results(): Observable<Results> {
    return this.http.get<Results>(this.url('results'));
  }

  coverTypes(): Observable<{ items: CoverType[] }> {
    return this.http.get<{ items: CoverType[] }>(this.url('cover-types'));
  }

  coverType(id: number): Observable<CoverType> {
    return this.http.get<CoverType>(this.url(`cover-types/${id}`));
  }

  records(page: number, coverType: number | null): Observable<Page<RecordSummary>> {
    let params = new HttpParams().set('page', page).set('per_page', 20);
    if (coverType !== null) params = params.set('cover_type', coverType);
    return this.http.get<Page<RecordSummary>>(this.url('records'), { params });
  }

  record(id: number): Observable<RecordDetail> {
    return this.http.get<RecordDetail>(this.url(`records/${id}`));
  }

  predict(model: string, input: PredictionInput): Observable<Prediction> {
    return this.http.post<Prediction>(this.url('predict'), { model, ...input });
  }

  submit(model: string, input: PredictionInput, note: string): Observable<Submission> {
    return this.http.post<Submission>(this.url('submissions'), { model, input, note });
  }

  submissions(): Observable<{ items: Submission[] }> {
    return this.http.get<{ items: Submission[] }>(this.url('submissions'));
  }
}

/** Turn an HttpErrorResponse (or anything else) into a short message for the UI. */
export function errorMessage(e: unknown): string {
  const err = e as { error?: { error?: string }; status?: number };
  if (err?.error?.error) return err.error.error;
  if (err?.status === 0) return 'Cannot reach the API. Is the PHP backend running?';
  return 'Something went wrong. Please try again.';
}
