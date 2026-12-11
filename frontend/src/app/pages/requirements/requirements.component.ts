import { Component, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RequirementService } from '../../services/requirement.service';
import { UserStory, TechniqueOption } from '../../models/requirement.model';
import { IconComponent } from '../../components/icon/icon.component';

@Component({
  selector: 'app-requirements',
  standalone: true,
  imports: [CommonModule, FormsModule, IconComponent],
  templateUrl: './requirements.component.html',
  styleUrls: ['./requirements.component.scss']
})
export class RequirementsComponent {
  readonly service = inject(RequirementService);

  readonly isEditingStory = signal<boolean>(false);
  readonly isAddingCriterion = signal<boolean>(false);
  readonly newCriterionText = signal<string>('');
  readonly notificationMessage = signal<string>('');

  editModel = {
    title: '',
    storyText: '',
    businessRulesText: ''
  };

  get stories(): UserStory[] {
    return this.service.stories();
  }

  get selectedStory(): UserStory {
    return this.service.selectedStory();
  }

  get selectedStoryId(): string {
    return this.service.selectedStoryId();
  }

  get lastSaved(): string {
    return this.service.lastSaved();
  }

  get techniques(): TechniqueOption[] {
    return this.service.techniques();
  }

  get availableModels(): string[] {
    return this.service.availableModels();
  }

  get selectedModel(): string {
    return this.service.selectedModel();
  }

  get modelError(): string {
    return this.service.modelError();
  }

  get modelProvider(): string {
    return this.service.modelProvider();
  }

  get isGenerating(): boolean {
    return this.service.isGenerating();
  }

  get isGeneratingSelectedStory(): boolean {
    return this.service.isGeneratingStory(this.selectedStoryId);
  }

  get generationMessage(): string {
    return this.service.generationMessage(this.selectedStoryId);
  }

  get activeGenerationStoryId(): string | null {
    return this.service.activeGenerationStoryId();
  }

  get hasGeneratedSuite(): boolean {
    return this.selectedStory.isGenerated;
  }

  select(id: string): void {
    this.service.selectStory(id);
    this.isEditingStory.set(false);
    this.isAddingCriterion.set(false);
  }

  toggleTechnique(id: TechniqueOption['id']): void {
    this.service.toggleTechnique(id);
  }

  selectModel(model: string): void {
    this.service.setSelectedModel(model);
  }

  onGenerate(): void {
    if (this.isGeneratingSelectedStory || this.hasGeneratedSuite) return;
    this.service.generateCasesForSelectedStory().subscribe({
      next: (result) => this.showNotification(`Generated ${result.count} cases in ${result.suite?.title || this.selectedStoryId}.`),
      error: (error) => this.showNotification(error?.error?.message || error?.message || 'AI generation failed.')
    });
  }

  startAddCriterion(): void {
    this.newCriterionText.set('');
    this.isAddingCriterion.set(true);
  }

  confirmAddCriterion(): void {
    const text = this.newCriterionText().trim();
    if (text) {
      this.service.addCriterion(this.selectedStoryId, text);
      this.newCriterionText.set('');
      this.isAddingCriterion.set(false);
      this.showNotification('Acceptance criterion added and saved.');
    }
  }

  cancelAddCriterion(): void {
    this.isAddingCriterion.set(false);
    this.newCriterionText.set('');
  }

  removeCriterion(index: number): void {
    this.service.removeCriterion(this.selectedStoryId, index);
  }

  startEditStory(): void {
    const story = this.selectedStory;
    this.editModel = {
      title: story.title,
      storyText: story.storyText,
      businessRulesText: story.businessRules.join('\n')
    };
    this.isEditingStory.set(true);
  }

  saveStoryEdit(): void {
    const rules = this.editModel.businessRulesText
      .split('\n')
      .map((r) => r.trim())
      .filter((r) => r.length > 0);

    this.service.updateStory(this.selectedStoryId, {
      title: this.editModel.title,
      storyText: this.editModel.storyText,
      businessRules: rules
    });
    this.isEditingStory.set(false);
    this.showNotification('User story details updated.');
  }

  cancelStoryEdit(): void {
    this.isEditingStory.set(false);
  }

  private showNotification(msg: string): void {
    this.notificationMessage.set(msg);
    setTimeout(() => {
      this.notificationMessage.set('');
    }, 3500);
  }
}
