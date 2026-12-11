import { Injectable, signal, computed, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { UserStory, TechniqueOption } from '../models/requirement.model';
import { TestCaseService } from './test-case.service';
import { TestCase } from '../models/test-case.model';
import { catchError, finalize, last, Observable, of, switchMap, takeWhile, tap, throwError, timeout, timer } from 'rxjs';

interface SuiteGenerationResponse {
  suite: any;
  count: number;
  test_cases: TestCase[];
}

interface GenerationJobStart {
  job_id: string;
  status: string;
}

interface GenerationJobStatus {
  job_id: string;
  status: 'queued' | 'running' | 'completed' | 'failed';
  result?: SuiteGenerationResponse;
  error?: string;
}

@Injectable({
  providedIn: 'root'
})
export class RequirementService {
  private http = inject(HttpClient);
  private testCaseService = inject(TestCaseService);

  readonly stories = signal<UserStory[]>([]);
  readonly selectedStoryId = signal<string>('US-05');
  readonly lastSaved = signal<string>(new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
  readonly isLoading = signal<boolean>(false);
  readonly availableModels = signal<string[]>([]);
  readonly selectedModel = signal<string>('');
  readonly modelError = signal<string>('');
  readonly modelProvider = signal<string>('');
  readonly generationByStory = signal<Record<string, string>>({});

  readonly techniques = signal<TechniqueOption[]>([
    { id: 'equivalence_partitioning', label: 'Equivalence partitioning', enabled: true },
    { id: 'boundary_value_analysis', label: 'Boundary value analysis', enabled: true },
    { id: 'decision_table', label: 'Decision table', enabled: false },
    { id: 'state_transition', label: 'State transition', enabled: false }
  ]);

  constructor() {
    this.loadStories();
    this.loadModels();
  }

  loadModels(): void {
    this.http.get<{ models: string[]; selected?: string; provider?: string }>('/api/ai/models').pipe(
      tap((response) => {
        this.availableModels.set(response.models || []);
        this.modelProvider.set(response.provider || 'AI');
        const preferred = response.selected && response.models?.includes(response.selected)
          ? response.selected
          : response.models?.[0] || '';
        this.selectedModel.set(preferred);
        this.modelError.set('');
      }),
      catchError((error) => {
        this.modelError.set(error?.error?.message || 'Could not load AI provider models.');
        return of(null);
      })
    ).subscribe();
  }

  setSelectedModel(model: string): void {
    this.selectedModel.set(model);
  }

  loadStories(): void {
    this.isLoading.set(true);
    this.http.get<any[]>('/api/user-stories').pipe(
      tap((apiStories) => {
        const mapped: UserStory[] = apiStories.map((s) => this.mapApiUserStory(s));
        this.stories.set(mapped);
        if (mapped.length > 0) {
          const currentExists = mapped.some((s) => s.id === this.selectedStoryId());
          if (!currentExists) {
            this.selectedStoryId.set(mapped[0].id);
          }
        }
        this.isLoading.set(false);
      }),
      catchError((err) => {
        console.error('Failed to load user stories from backend', err);
        this.isLoading.set(false);
        return of([]);
      })
    ).subscribe();
  }

  private mapApiUserStory(s: any): UserStory {
    return {
      id: s.id,
      title: s.title,
      storyText: s.story_text || s.storyText || '',
      acceptanceCriteria: Array.isArray(s.acceptance_criteria)
        ? s.acceptance_criteria
        : Array.isArray(s.acceptanceCriteria)
        ? s.acceptanceCriteria
        : [],
      businessRules: Array.isArray(s.business_rules)
        ? s.business_rules
        : Array.isArray(s.businessRules)
        ? s.businessRules
        : [],
      testCaseCount: s.test_cases_count ?? s.testCaseCount ?? 0,
      // A legacy failed generation could leave an empty suite row. Only real
      // cases make a story generated and block the Generate button.
      isGenerated: (s.test_cases_count ?? s.testCaseCount ?? 0) > 0
    };
  }

  readonly totalStoriesCount = computed(() => this.stories().length);
  readonly isGenerating = computed(() => Object.keys(this.generationByStory()).length > 0);

  readonly selectedStory = computed(() => {
    const list = this.stories();
    return list.find((s) => s.id === this.selectedStoryId()) || list[0] || {
      id: '',
      title: '',
      storyText: '',
      acceptanceCriteria: [],
      businessRules: [],
      testCaseCount: 0,
      isGenerated: false
    };
  });

  selectStory(id: string): void {
    this.selectedStoryId.set(id);
  }

  isGeneratingStory(storyId: string): boolean {
    return !!this.generationByStory()[storyId];
  }

  generationMessage(storyId: string): string {
    return this.generationByStory()[storyId] || '';
  }

  activeGenerationStoryId(): string | null {
    return Object.keys(this.generationByStory())[0] || null;
  }

  toggleTechnique(id: TechniqueOption['id']): void {
    this.techniques.update((list) =>
      list.map((t) => (t.id === id ? { ...t, enabled: !t.enabled } : t))
    );
    this.touchSaved();
  }

  addCriterion(storyId: string, criterion: string): void {
    const trimmed = criterion.trim();
    if (!trimmed) return;

    let updatedCriteria: string[] = [];
    this.stories.update((list) =>
      list.map((s) => {
        if (s.id === storyId) {
          updatedCriteria = [...s.acceptanceCriteria, trimmed];
          return { ...s, acceptanceCriteria: updatedCriteria };
        }
        return s;
      })
    );
    this.touchSaved();

    // Persist to backend
    this.http.put(`/api/user-stories/${storyId}`, {
      acceptance_criteria: updatedCriteria
    }).pipe(
      catchError((err) => {
        console.error(`Failed to update criteria for story ${storyId}`, err);
        return of(null);
      })
    ).subscribe();
  }

  removeCriterion(storyId: string, index: number): void {
    let updatedCriteria: string[] = [];
    this.stories.update((list) =>
      list.map((s) => {
        if (s.id === storyId) {
          updatedCriteria = s.acceptanceCriteria.filter((_, i) => i !== index);
          return { ...s, acceptanceCriteria: updatedCriteria };
        }
        return s;
      })
    );
    this.touchSaved();

    // Persist to backend
    this.http.put(`/api/user-stories/${storyId}`, {
      acceptance_criteria: updatedCriteria
    }).pipe(
      catchError((err) => {
        console.error(`Failed to update criteria for story ${storyId}`, err);
        return of(null);
      })
    ).subscribe();
  }

  updateStory(storyId: string, updates: Partial<UserStory>): void {
    this.stories.update((list) =>
      list.map((s) => (s.id === storyId ? { ...s, ...updates } : s))
    );
    this.touchSaved();

    // Prepare payload matching Laravel backend column names
    const payload: any = {};
    if (updates.title !== undefined) payload.title = updates.title;
    if (updates.storyText !== undefined) payload.story_text = updates.storyText;
    if (updates.acceptanceCriteria !== undefined) payload.acceptance_criteria = updates.acceptanceCriteria;
    if (updates.businessRules !== undefined) payload.business_rules = updates.businessRules;
    if (updates.isGenerated !== undefined) payload.is_generated = updates.isGenerated;

    this.http.put(`/api/user-stories/${storyId}`, payload).pipe(
      catchError((err) => {
        console.error(`Failed to update story ${storyId}`, err);
        return of(null);
      })
    ).subscribe();
  }

  private touchSaved(): void {
    const now = new Date();
    this.lastSaved.set(now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
  }

  generateCasesForSelectedStory(): Observable<SuiteGenerationResponse> {
    const story = this.selectedStory();
    return this.generateCasesForStory(story.id);
  }

  generateCasesForStory(storyId: string): Observable<SuiteGenerationResponse> {
    const story = this.stories().find((item) => item.id === storyId);
    if (!story || !story.id) return of({ suite: null, count: 0, test_cases: [] });
    if (this.isGeneratingStory(story.id)) return of({ suite: null, count: 0, test_cases: [] });
    if (this.isGenerating()) {
      return throwError(() => new Error(`Generation is already running for ${this.activeGenerationStoryId()}.`));
    }

    const enabledTechniques = this.techniques()
      .filter((t) => t.enabled)
      .map((t) => t.label);

    this.setGenerationState(story.id, 'Submitting generation request…');
    return this.http.post<GenerationJobStart>(
      `/api/user-stories/${story.id}/generate-suite`,
      { techniques: enabledTechniques, model: this.selectedModel() }
    ).pipe(
      timeout({ first: 15000 }),
      switchMap((start) => timer(0, 2000).pipe(
        switchMap(() => this.http.get<GenerationJobStatus>(`/api/ai/generation-jobs/${start.job_id}`).pipe(
          timeout({ first: 15000 })
        )),
        tap((job) => {
          if (job.status === 'queued') this.setGenerationState(story.id, 'Waiting for AI worker…');
          if (job.status === 'running') this.setGenerationState(story.id, 'AI is generating this suite…');
        }),
        takeWhile((job) => job.status === 'queued' || job.status === 'running', true),
        last(),
        switchMap((job) => job.status === 'completed' && job.result
          ? of(job.result)
          : throwError(() => new Error(job.error || 'AI generation failed.')))
      )),
      tap((result) => {
        this.testCaseService.refresh();
        this.loadStories();
      }),
      catchError((error) => {
        if (error?.name === 'TimeoutError') {
          return throwError(() => new Error(
            'Generation status stopped responding. The request was released; refresh later to see whether the suite completed.'
          ));
        }
        return throwError(() => error);
      }),
      finalize(() => this.clearGenerationState(story.id))
    );
  }

  private setGenerationState(storyId: string, message: string): void {
    this.generationByStory.update((current) => ({ ...current, [storyId]: message }));
  }

  private clearGenerationState(storyId: string): void {
    this.generationByStory.update((current) => {
      const { [storyId]: _removed, ...remaining } = current;
      return remaining;
    });
  }
}
