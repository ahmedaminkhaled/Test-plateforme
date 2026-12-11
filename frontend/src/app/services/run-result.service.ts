import { Injectable, signal, computed, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { RunSummary } from '../models/run-result.model';
import { catchError, finalize, of, switchMap, tap, throwError } from 'rxjs';

@Injectable({
  providedIn: 'root'
})
export class RunResultService {
  private http = inject(HttpClient);

  readonly runs = signal<RunSummary[]>([]);
  readonly selectedRunId = signal<number>(0);
  readonly isExecuting = signal<boolean>(false);
  readonly executionStatusMessage = signal<string>('');
  readonly isLoading = signal<boolean>(false);

  constructor() {
    this.loadRuns();
  }

  loadRuns(preferredRunId?: number): void {
    this.isLoading.set(true);
    this.http.get<any[]>('/api/test-runs').pipe(
      tap((apiRuns) => {
        const mapped: RunSummary[] = apiRuns.map((r) => this.mapApiRun(r));
        this.runs.set(mapped);
        const selectedId = preferredRunId ?? this.selectedRunId();
        this.selectedRunId.set(mapped.some((r) => r.runId === selectedId) ? selectedId : (mapped[0]?.runId ?? 0));
        this.isLoading.set(false);
      }),
      catchError((err) => {
        console.error('Failed to load test runs from backend', err);
        this.isLoading.set(false);
        return of([]);
      })
    ).subscribe();
  }

  private mapApiRun(r: any): RunSummary {
    return {
      runId: r.id,
      timestamp: r.timestamp_label || r.timestamp || 'Recent run',
      browsers: Array.isArray(r.browsers) ? r.browsers : [],
      totalTests: r.total_tests ?? r.totalTests ?? 0,
      passedTests: r.passed_tests ?? r.passedTests ?? 0,
      failedTests: r.failed_tests ?? r.failedTests ?? 0,
      skippedTests: r.skipped_tests ?? r.skippedTests ?? 0,
      suites: Array.isArray(r.suites) ? r.suites : [],
      anomalies: Array.isArray(r.anomalies) ? r.anomalies : []
    };
  }

  readonly currentRun = computed(() => {
    const list = this.runs();
    return list.find((r) => r.runId === this.selectedRunId()) || list[0] || {
      runId: 0,
      timestamp: 'No runs recorded',
      browsers: [],
      totalTests: 0,
      passedTests: 0,
      failedTests: 0,
      skippedTests: 0,
      suites: [],
      anomalies: []
    };
  });

  readonly reportsCount = computed(() => this.runs().length);
  readonly hasRuns = computed(() => this.runs().length > 0);

  selectRun(runId: number): void {
    this.selectedRunId.set(runId);
  }

  triggerRun(callback?: () => void): void {
    this.isExecuting.set(true);
    this.executionStatusMessage.set('Loading latest generated suite...');
    this.http.get<any[]>('/api/test-suites').pipe(
      switchMap((suites) => {
        const suite = suites[0];
        if (!suite) return throwError(() => new Error('No generated test suite exists yet.'));
        this.executionStatusMessage.set(`Executing ${suite.title}...`);
        return this.http.post<{ run_id?: number }>(`/api/test-suites/${suite.id}/run`, {});
      }),
      tap((result) => {
        this.loadRuns(result.run_id);
        this.executionStatusMessage.set(result.run_id ? `Saved Run ${result.run_id}.` : 'Suite completed.');
        if (callback) callback();
      }),
      catchError((err) => {
        console.error('Real suite execution failed', err);
        this.executionStatusMessage.set(err?.error?.message || err.message || 'Execution failed.');
        return of(null);
      }),
      finalize(() => {
        this.isExecuting.set(false);
      })
    ).subscribe();
  }

  exportCurrentRunHtml(): void {
    const run = this.currentRun();
    const escapeHtml = (value: unknown): string => String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
    const passRate = run.totalTests ? Math.round((run.passedTests / run.totalTests) * 100) : 0;
    const suites = run.suites.map((suite) => `
      <tr><td>${escapeHtml(suite.name)}</td><td>${suite.passed} / ${suite.total}</td><td>${suite.percentage}%</td></tr>`).join('');
    const anomalies = run.anomalies.length
      ? run.anomalies.map((item) => `
        <tr><td>${escapeHtml(item.testId)}</td><td>${escapeHtml(item.testTitle)}</td><td>${escapeHtml(item.suite)}</td><td>${escapeHtml(item.badgeText)}</td><td>${escapeHtml(item.description)}</td></tr>`).join('')
      : '<tr><td colspan="5">No failures or anomalies detected.</td></tr>';
    const report = `<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Testgen Run ${run.runId} Report</title><style>
body{font-family:Arial,sans-serif;color:#36261f;max-width:1000px;margin:40px auto;padding:0 24px;background:#fbf7f1}h1{margin-bottom:4px}.muted{color:#765f52}.summary{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:28px 0}.stat,table{background:#fff;border:1px solid #eadfd4;border-radius:8px}.stat{padding:16px}.stat strong{font-size:28px;display:block}table{width:100%;border-collapse:collapse;margin:12px 0 28px}th,td{padding:12px;text-align:left;border-bottom:1px solid #eadfd4;vertical-align:top}th{background:#f4eadf}.pass{color:#277c5a}.fail{color:#bf4e42}@media(max-width:640px){.summary{grid-template-columns:repeat(2,1fr)}}</style></head><body>
<h1>Testgen execution report</h1><p class="muted">Run ${run.runId} · ${escapeHtml(run.timestamp)} · ${escapeHtml(run.browsers.join(', ') || 'Browser not recorded')}</p>
<section class="summary"><div class="stat"><span>Total</span><strong>${run.totalTests}</strong></div><div class="stat pass"><span>Passed</span><strong>${run.passedTests}</strong></div><div class="stat fail"><span>Failed</span><strong>${run.failedTests}</strong></div><div class="stat"><span>Pass rate</span><strong>${passRate}%</strong></div></section>
<h2>Suite results</h2><table><thead><tr><th>Suite</th><th>Passed</th><th>Pass rate</th></tr></thead><tbody>${suites || '<tr><td colspan="3">No suite data recorded.</td></tr>'}</tbody></table>
<h2>Failures and anomalies</h2><table><thead><tr><th>Test ID</th><th>Test case</th><th>Suite</th><th>Result</th><th>Details</th></tr></thead><tbody>${anomalies}</tbody></table>
</body></html>`;
    const blob = new Blob([report], { type: 'text/html;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const downloadAnchor = document.createElement('a');
    downloadAnchor.setAttribute('href', url);
    downloadAnchor.setAttribute('download', `testgen-run-${run.runId}-report.html`);
    document.body.appendChild(downloadAnchor);
    downloadAnchor.click();
    downloadAnchor.remove();
    URL.revokeObjectURL(url);
  }
}
