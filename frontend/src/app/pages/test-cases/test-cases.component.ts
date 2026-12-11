import { Component, inject, signal, computed } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { TestCaseService } from '../../services/test-case.service';
import { RequirementService } from '../../services/requirement.service';
import { TestCase } from '../../models/test-case.model';
import { IconComponent } from '../../components/icon/icon.component';

@Component({
  selector: 'app-test-cases',
  standalone: true,
  imports: [CommonModule, FormsModule, IconComponent],
  templateUrl: './test-cases.component.html',
  styleUrls: ['./test-cases.component.scss']
})
export class TestCasesComponent {
  readonly service = inject(TestCaseService);
  private reqService = inject(RequirementService);

  readonly showFilterMenu = signal<boolean>(false);
  readonly isEditing = signal<boolean>(false);
  readonly showGenerateDialog = signal<boolean>(false);
  readonly generatingCodeCaseId = signal<string | null>(null);
  readonly runningCaseId = signal<string | null>(null);
  readonly isRegeneratingCase = signal<boolean>(false);
  readonly actionError = signal<{ caseId: string; message: string } | null>(null);

  // Edit form model
  editModel = {
    title: '',
    objective: '',
    preconditions: '',
    steps: '',
    expected_result: ''
  };

  get cases(): TestCase[] {
    return this.service.filteredCases();
  }

  get totalCases(): number {
    return this.service.totalCount();
  }

  get reviewedCount(): number {
    return this.service.reviewedCount();
  }

  get totalStories(): number {
    return this.service.uniqueStoriesCount();
  }

  get availableModels(): string[] {
    return this.reqService.availableModels();
  }

  get selectedModel(): string {
    return this.reqService.selectedModel();
  }

  get modelError(): string {
    return this.reqService.modelError();
  }

  get modelProvider(): string {
    return this.reqService.modelProvider();
  }

  get isGenerating(): boolean {
    return this.reqService.isGenerating();
  }

  get selectedCase(): TestCase | undefined {
    return this.service.selectedCase();
  }

  get selectedCaseId(): string {
    return this.service.selectedCaseId();
  }

  get isGeneratingCodeForSelectedCase(): boolean {
    return this.generatingCodeCaseId() === this.selectedCaseId;
  }

  get isRunningSelectedCase(): boolean {
    return this.runningCaseId() === this.selectedCaseId;
  }

  get selectedActionError(): string {
    const error = this.actionError();
    return error?.caseId === this.selectedCaseId ? error.message : '';
  }

  codeStatus(tc: TestCase): string {
    if (this.generatingCodeCaseId() === tc.id) return `Generating Selenium for ${tc.id}…`;
    if (tc.code_generated_at) return 'Selenium code generated';
    return 'Selenium code not generated';
  }

  lastRunStatus(tc: TestCase): string {
    if (this.runningCaseId() === tc.id) return `Running ${tc.id}…`;
    if (!tc.last_run_status) return 'Not run yet';
    return `Last run: ${tc.last_run_status}${tc.last_run_id ? ` · Run ${tc.last_run_id}` : ''}`;
  }

  formatTimestamp(value?: string | null): string {
    return value ? new Date(value).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '';
  }

  get searchQuery(): string {
    return this.service.searchQuery();
  }

  set searchQuery(val: string) {
    this.service.searchQuery.set(val);
  }

  get filterStatus(): string | null {
    return this.service.filterStatus();
  }

  get filterStory(): string | null {
    return this.service.filterStory();
  }

  readonly availableStories = computed(() => {
    return this.reqService.stories();
  });

  statusLabel(): string {
    const s = this.filterStatus;
    if (s === 'needs_review') return 'Needs review';
    if (s === 'approved') return 'Approved';
    if (s === 'edited') return 'Edited';
    if (s === 'rejected') return 'Rejected';
    return s || '';
  }

  storyLabel(): string {
    const storyId = this.filterStory;
    const story = this.availableStories().find((s) => s.id === storyId);
    return story ? `${story.id} (${story.title})` : storyId || '';
  }

  toggleFilterMenu(): void {
    this.showFilterMenu.update((v) => !v);
  }

  setStatusFilter(status: string | null): void {
    this.service.setStatusFilter(status);
    this.showFilterMenu.set(false);
  }

  setStoryFilter(storyId: string | null): void {
    this.service.setStoryFilter(storyId);
    this.showFilterMenu.set(false);
  }

  selectModel(model: string): void {
    this.reqService.setSelectedModel(model);
  }

  resetAllFilters(): void {
    this.service.clearStatusFilter();
    this.service.clearStoryFilter();
    this.service.searchQuery.set('');
  }

  select(id: string): void {
    this.service.selectCase(id);
    this.isEditing.set(false);
    this.actionError.set(null);
  }

  approve(): void {
    this.service.approveCurrent();
  }

  reject(): void {
    this.service.rejectCurrent();
  }

  startEdit(): void {
    const curr = this.selectedCase;
    if (curr) {
      this.editModel = {
        title: curr.title,
        objective: curr.objective,
        preconditions: curr.preconditions.join('\n'),
        steps: curr.steps
          .slice()
          .sort((a, b) => a.order - b.order)
          .map((step) => step.action)
          .join('\n'),
        expected_result: curr.expected_result
      };
      this.isEditing.set(true);
    }
  }

  saveEdit(): void {
    const curr = this.selectedCase;
    if (curr) {
      this.service.updateCaseDetails(curr.id, {
        title: this.editModel.title,
        objective: this.editModel.objective,
        preconditions: this.editModel.preconditions.split('\n').filter((l) => l.trim().length > 0),
        steps: this.editModel.steps
          .split('\n')
          .map((action) => action.trim())
          .filter((action) => action.length > 0)
          .map((action, index) => ({ order: index + 1, action })),
        expected_result: this.editModel.expected_result
      });
      this.isEditing.set(false);
    }
  }

  regenerateRejectedCase(): void {
    const curr = this.selectedCase;
    if (!curr || curr.status !== 'rejected' || this.isRegeneratingCase()) return;

    this.isRegeneratingCase.set(true);
    this.actionError.set(null);
    this.service.regenerateRejectedCase(curr.id, this.reqService.selectedModel()).subscribe({
      next: () => {
        this.isRegeneratingCase.set(false);
        this.service.refresh();
      },
      error: (error) => {
        const message = error?.error?.message || 'Test-case regeneration failed.';
        const detail = error?.error?.detail || error?.error?.errors?.join(' ');
        this.actionError.set({ caseId: curr.id, message: detail ? `${message} ${detail}` : message });
        this.isRegeneratingCase.set(false);
      }
    });
  }

  generateCode(): void {
    const curr = this.selectedCase;
    if (!curr || this.generatingCodeCaseId()) return;

    this.generatingCodeCaseId.set(curr.id);
    this.actionError.set(null);
    this.service.generateCode(curr.id, this.reqService.selectedModel()).subscribe({
      next: () => {
        this.service.refresh();
        this.generatingCodeCaseId.set(null);
      },
      error: (error) => {
        const message = error?.error?.message || 'Code generation failed.';
        const detail = error?.error?.detail;
        this.actionError.set({ caseId: curr.id, message: detail ? `${message} ${detail}` : message });
        this.generatingCodeCaseId.set(null);
      }
    });
  }

  runTest(): void {
    const curr = this.selectedCase;
    if (!curr) return;

    if (this.runningCaseId()) return;
    this.runningCaseId.set(curr.id);
    this.actionError.set(null);
    this.service.runTest(curr.id, this.reqService.selectedModel()).subscribe({
      next: () => {
        this.service.refresh();
        this.runningCaseId.set(null);
      },
      error: (error) => {
        this.actionError.set({ caseId: curr.id, message: error?.error?.message || 'Test execution failed.' });
        this.runningCaseId.set(null);
      }
    });
  }

  runSuite(): void {
    const curr = this.selectedCase;
    const suiteId = curr?.suite_id;
    if (!suiteId) {
      this.actionError.set({ caseId: curr?.id || this.selectedCaseId, message: 'This case is not attached to a generated suite.' });
      return;
    }

    if (this.runningCaseId()) return;
    this.runningCaseId.set(curr.id);
    this.actionError.set(null);
    this.service.runSuite(suiteId, this.reqService.selectedModel()).subscribe({
      next: () => {
        this.service.refresh();
        this.runningCaseId.set(null);
      },
      error: (error) => {
        this.actionError.set({ caseId: curr.id, message: error?.error?.message || 'Suite execution failed.' });
        this.runningCaseId.set(null);
      }
    });
  }

  cancelEdit(): void {
    this.isEditing.set(false);
  }

  clearStatus(): void {
    this.service.clearStatusFilter();
  }

  clearStory(): void {
    this.service.clearStoryFilter();
  }

  openGenerateDialog(): void {
    this.showGenerateDialog.set(true);
  }

  closeGenerateDialog(): void {
    this.showGenerateDialog.set(false);
  }

  generateForStory(storyId: string): void {
    if (this.reqService.isGenerating()) return;
    this.reqService.selectStory(storyId);
    this.reqService.generateCasesForSelectedStory().subscribe({
      next: () => {
        this.showGenerateDialog.set(false);
        this.service.setStoryFilter(storyId);
      },
      error: () => this.showGenerateDialog.set(false)
    });
  }

}
