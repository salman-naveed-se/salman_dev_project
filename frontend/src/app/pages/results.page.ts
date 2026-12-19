import { DecimalPipe, PercentPipe } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService, errorMessage } from '../core/api.service';
import { Results } from '../core/models';

/** Home page: the research question, the models' metrics and the comparison with the paper. */
@Component({
  selector: 'app-results-page',
  imports: [DecimalPipe, PercentPipe, RouterLink],
  template: `
    <section class="hero">
      <h1>Which forest grows here?</h1>
      <p>
        Predict the tree cover of a 30&nbsp;m land cell from terrain and soil data. Trained on the UCI
        Covertype dataset (581,012 cells, 54 features, 7 cover types) and served by a PHP&nbsp;8 API.
      </p>
      <a class="button primary" routerLink="/predict">Predict a cover type</a>
    </section>

    <h2 id="results">Model results</h2>
    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    @if (results(); as r) {
      <div class="scroll">
        <table>
          <thead>
            <tr><th>Model</th><th>Accuracy</th><th>Precision</th><th>Recall</th><th>F1</th><th>ROC-AUC</th></tr>
          </thead>
          <tbody>
            @for (m of r.models; track m.key) {
              <tr [class.highlight]="m.key === 'proposed_tree'">
                <th scope="row">{{ m.label }}</th>
                <td>{{ m.metrics.accuracy | percent: '1.2-2' }}</td>
                <td>{{ m.metrics.precision | number: '1.4-4' }}</td>
                <td>{{ m.metrics.recall | number: '1.4-4' }}</td>
                <td>{{ m.metrics.f1 | number: '1.4-4' }}</td>
                <td>{{ m.metrics.roc_auc | number: '1.4-4' }}</td>
              </tr>
            }
          </tbody>
        </table>
      </div>
      <p class="note">80/20 stratified split, random_state 42, weighted averages, 116,203 test records.</p>

      <h2 id="paper">Against the baseline paper</h2>
      <p class="note">{{ r.paper.citation }}</p>
      <div class="scroll">
        <table>
          <thead><tr><th>Metric</th><th>Paper ({{ r.paper.model }})</th><th>Our reproduction</th><th>Our proposed model</th></tr></thead>
          <tbody>
            @for (metric of metrics; track metric) {
              <tr>
                <th scope="row">{{ metric }}</th>
                <td>{{ fmt(r.comparison['decision_tree'][metric].paper) }}</td>
                <td>{{ fmt(r.comparison['decision_tree'][metric].ours) }}</td>
                <td>{{ fmt(r.comparison['proposed_tree'][metric].ours) }}</td>
              </tr>
            }
          </tbody>
        </table>
      </div>
      @if (r.paper.metrics['accuracy'] === null) {
        <p class="note">Paper values are shown as "—" until they are entered in research/paper_baseline.json.</p>
      }
    }
  `,
})
export class ResultsPage {
  private readonly api = inject(ApiService);
  readonly metrics = ['accuracy', 'precision', 'recall', 'f1', 'roc_auc'];
  readonly results = signal<Results | null>(null);
  readonly error = signal('');

  constructor() {
    this.api.results().subscribe({ next: r => this.results.set(r), error: e => this.error.set(errorMessage(e)) });
  }

  fmt(v: number | null): string {
    return v === null ? '—' : v.toFixed(4);
  }
}
