import { Component, OnInit, inject, signal, computed } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ApiService, KnowledgeBaseResponse } from '../../services/api.service';
import { IconComponent } from '../../components/icon/icon.component';

@Component({
  selector: 'app-knowledge-base',
  standalone: true,
  imports: [CommonModule, IconComponent],
  templateUrl: './knowledge-base.component.html',
  styleUrls: ['./knowledge-base.component.scss']
})
export class KnowledgeBaseComponent implements OnInit {
  private api = inject(ApiService);

  readonly loading = signal(true);
  readonly reingesting = signal(false);
  readonly data = signal<KnowledgeBaseResponse | null>(null);
  readonly error = signal('');
  readonly actionMessage = signal('');
  readonly lastUpdated = signal('');

  readonly categoryCount = computed(() => new Set(this.data()?.documents.map((doc) => doc.category) ?? []).size);

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set('');
    this.api.getKnowledgeBase().subscribe({
      next: (data) => {
        this.data.set(data);
        this.lastUpdated.set(new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
        this.loading.set(false);
      },
      error: (error) => {
        this.error.set(error?.error?.message || error?.error?.detail || 'Could not load the knowledge-base inventory.');
        this.loading.set(false);
      }
    });
  }

  reingest(): void {
    if (this.reingesting()) return;
    this.reingesting.set(true);
    this.error.set('');
    this.actionMessage.set('Rebuilding the vector index and resetting AI memory…');

    this.api.reingestKnowledgeBase().subscribe({
      next: (data) => {
        this.data.set(data);
        this.lastUpdated.set(new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
        this.actionMessage.set(data.message || 'Knowledge base re-ingested and AI service reset.');
        this.reingesting.set(false);
      },
      error: (error) => {
        this.error.set(error?.error?.message || error?.error?.detail || 'Re-ingestion failed. The existing index was left unchanged.');
        this.actionMessage.set('');
        this.reingesting.set(false);
      }
    });
  }

  formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    return `${(bytes / 1024).toFixed(1)} KB`;
  }
}
