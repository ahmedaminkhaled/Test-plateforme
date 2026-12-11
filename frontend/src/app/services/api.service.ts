import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, catchError, of } from 'rxjs';

export interface HealthResponse {
  status: string;
  app_env?: string;
  timestamp?: string;
  database?: string;
  services?: Record<string, { status: string; message?: string; models?: number; checks?: Record<string, any> }>;
}

export interface KnowledgeBaseDocument {
  source: string;
  category: string;
  chunks: number;
  bytes: number;
}

export interface KnowledgeBaseResponse {
  documents: KnowledgeBaseDocument[];
  index: { status: 'ready' | 'not_indexed'; chunks: number };
  message?: string;
  ai_reset?: { rag_pipeline: string; code_generator: string };
}

@Injectable({
  providedIn: 'root'
})
export class ApiService {
  private http = inject(HttpClient);

  getHealth(): Observable<HealthResponse> {
    return this.http.get<HealthResponse>('/api/health').pipe(
      catchError((error) => {
        return of({
          status: 'offline',
          app_env: 'backend unavailable (' + (error.statusText || error.message || 'connection failed') + ')'
        });
      })
    );
  }

  getKnowledgeBase(): Observable<KnowledgeBaseResponse> {
    return this.http.get<KnowledgeBaseResponse>('/api/ai/knowledge-base');
  }

  reingestKnowledgeBase(): Observable<KnowledgeBaseResponse> {
    return this.http.post<KnowledgeBaseResponse>('/api/ai/knowledge-base/reingest', {});
  }
}
