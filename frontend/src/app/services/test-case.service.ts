import { Injectable, signal, computed, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { TestCase } from '../models/test-case.model';
import { catchError, of, tap } from 'rxjs';

@Injectable({
  providedIn: 'root'
})
export class TestCaseService {
  private http = inject(HttpClient);

  readonly cases = signal<TestCase[]>([]);
  readonly selectedCaseId = signal<string>('TC-014');
  readonly searchQuery = signal<string>('');
  readonly filterStatus = signal<string | null>(null);
  readonly filterStory = signal<string | null>(null);
  readonly isLoading = signal<boolean>(false);

  constructor() {
    this.loadCases();
  }

  loadCases(): void {
    this.isLoading.set(true);
    this.http.get<any[]>('/api/test-cases').pipe(
      tap((apiCases) => {
        const mapped: TestCase[] = apiCases.map((c) => this.mapApiTestCase(c));
        this.cases.set(mapped);
        if (mapped.length > 0) {
          const currentExists = mapped.some((c) => c.id === this.selectedCaseId());
          if (!currentExists) {
            this.selectedCaseId.set(mapped[0].id);
          }
        }
        this.isLoading.set(false);
      }),
      catchError((err) => {
        console.error('Failed to load test cases from backend', err);
        this.isLoading.set(false);
        return of([]);
      })
    ).subscribe();
  }

  private mapApiTestCase(c: any): TestCase {
    return {
      id: c.id,
      user_story: c.user_story || c.user_story_id,
      suite_id: c.suite_id,
      suite_title: c.suite?.title || c.suite_title,
      user_story_title: c.user_story_title,
      title: c.title || c.id,
      objective: c.objective || '',
      preconditions: Array.isArray(c.preconditions) ? c.preconditions : [],
      test_data: c.test_data || {},
      steps: Array.isArray(c.steps) ? c.steps : [],
      expected_result: c.expected_result || '',
      type: c.type || 'positive',
      design_technique: c.design_technique || 'Equivalence partitioning',
      acceptance_criterion_covered: c.acceptance_criterion_covered || '',
      status: c.status || 'needs_review',
      attachment_note: c.attachment_note,
      code_file: c.code_file,
      code_generated_at: c.code_generated_at,
      last_run_status: c.last_run_status,
      last_run_id: c.last_run_id,
      last_run_at: c.last_run_at,
    };
  }

  readonly totalCount = computed(() => this.cases().length);

  readonly reviewedCount = computed(() => {
    return this.cases().filter((c) => c.status !== 'needs_review').length;
  });

  readonly uniqueStoriesCount = computed(() => {
    const stories = new Set(this.cases().map((c) => c.user_story));
    return Math.max(stories.size, 1);
  });

  readonly selectedCase = computed(() => {
    const list = this.cases();
    return list.find((c) => c.id === this.selectedCaseId()) || list[0];
  });

  readonly filteredCases = computed(() => {
    let list = this.cases();
    const query = this.searchQuery().toLowerCase().trim();
    const status = this.filterStatus();
    const story = this.filterStory();

    if (query) {
      list = list.filter(
        (c) =>
          c.id.toLowerCase().includes(query) ||
          c.title.toLowerCase().includes(query) ||
          c.objective.toLowerCase().includes(query) ||
          c.design_technique.toLowerCase().includes(query)
      );
    }
    if (status) {
      list = list.filter((c) => c.status === status);
    }
    if (story) {
      list = list.filter((c) => c.user_story === story);
    }
    return list;
  });

  selectCase(id: string): void {
    this.selectedCaseId.set(id);
  }

  updateStatus(id: string, newStatus: TestCase['status']): void {
    // Optimistic UI update
    this.cases.update((items) =>
      items.map((item) => (item.id === id ? { ...item, status: newStatus } : item))
    );

    // Persist to backend API
    this.http.put(`/api/test-cases/${id}`, { status: newStatus }).pipe(
      catchError((err) => {
        console.error(`Failed to update status for ${id}`, err);
        return of(null);
      })
    ).subscribe();
  }

  updateCaseDetails(id: string, updates: Partial<TestCase>): void {
    // Optimistic UI update
    this.cases.update((items) =>
      items.map((item) => (item.id === id ? { ...item, ...updates, status: 'edited' } : item))
    );

    // Persist to backend API
    const payload: any = { ...updates, status: 'edited' };
    this.http.put(`/api/test-cases/${id}`, payload).pipe(
      catchError((err) => {
        console.error(`Failed to update case ${id}`, err);
        return of(null);
      })
    ).subscribe();
  }

  approveCurrent(): void {
    const curr = this.selectedCase();
    if (curr) {
      this.updateStatus(curr.id, 'approved');
      this.moveNext();
    }
  }

  rejectCurrent(): void {
    const curr = this.selectedCase();
    if (curr) {
      this.updateStatus(curr.id, 'rejected');
      this.moveNext();
    }
  }

  moveNext(): void {
    const list = this.filteredCases();
    const idx = list.findIndex((c) => c.id === this.selectedCaseId());
    if (idx >= 0 && idx < list.length - 1) {
      this.selectedCaseId.set(list[idx + 1].id);
    }
  }

  movePrevious(): void {
    const list = this.filteredCases();
    const idx = list.findIndex((c) => c.id === this.selectedCaseId());
    if (idx > 0) {
      this.selectedCaseId.set(list[idx - 1].id);
    }
  }

  clearStatusFilter(): void {
    this.filterStatus.set(null);
  }

  clearStoryFilter(): void {
    this.filterStory.set(null);
  }

  setStatusFilter(status: string | null): void {
    this.filterStatus.set(status);
  }

  setStoryFilter(story: string | null): void {
    this.filterStory.set(story);
  }

  addGeneratedCases(newCases: TestCase[]): void {
    // Add to UI immediately
    this.cases.update((all) => [...all, ...newCases]);
    if (newCases.length > 0) {
      this.selectedCaseId.set(newCases[0].id);
    }

    // Persist each new test case to backend
    for (const tc of newCases) {
      const payload = {
        id: tc.id,
        user_story_id: tc.user_story,
        user_story_title: tc.user_story_title,
        title: tc.title,
        objective: tc.objective,
        preconditions: tc.preconditions,
        test_data: tc.test_data || {},
        steps: tc.steps,
        expected_result: tc.expected_result,
        type: tc.type,
        design_technique: tc.design_technique,
        acceptance_criterion_covered: tc.acceptance_criterion_covered,
        status: tc.status
      };

      this.http.post('/api/test-cases', payload).pipe(
        catchError((err) => {
          console.error(`Failed to save generated test case ${tc.id} to backend`, err);
          return of(null);
        })
      ).subscribe();
    }
  }

  refresh(): void {
    this.loadCases();
  }

  generateCode(id: string, model?: string) {
    return this.http.post<{ status: string; file: string; test_case?: any }>(`/api/test-cases/${id}/generate-code`, { model });
  }

  regenerateRejectedCase(id: string, model?: string) {
    return this.http.post<TestCase>(`/api/test-cases/${id}/regenerate`, { model });
  }

  runTest(id: string, model?: string) {
    return this.http.post<{ status: string; file?: string; output?: string; exit_code?: number; run_id?: number; test_case?: any }>(
      `/api/test-cases/${id}/run`,
      { model }
    );
  }

  runSuite(suiteId: string, model?: string) {
    return this.http.post<{ status: string; count: number; passed: number; failed: number; run_id?: number }>(
      `/api/test-suites/${suiteId}/run`,
      { model }
    );
  }
}
