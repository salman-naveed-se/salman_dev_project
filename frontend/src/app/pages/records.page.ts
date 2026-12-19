import { Component, OnInit, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService, errorMessage } from '../core/api.service';
import { Page, RecordDetail, RecordSummary } from '../core/models';

const COVER_NAMES = ['Spruce/Fir', 'Lodgepole Pine', 'Ponderosa Pine', 'Cottonwood/Willow', 'Aspen', 'Douglas-fir', 'Krummholz'];

/** Record list: 700 sample land cells from the dataset, filterable and paginated. */
@Component({
  selector: 'app-records-page',
  imports: [FormsModule, RouterLink],
  template: `
    <h1>Dataset records</h1>
    <p>A stratified sample of 700 land cells (100 per cover type) from the Covertype dataset.</p>
    <label class="inline">Cover type
      <select [ngModel]="coverType()" (ngModelChange)="filter($event)" name="coverType">
        <option [ngValue]="null">All</option>
        @for (n of names; track $index) { <option [ngValue]="$index + 1">{{ $index + 1 }}. {{ n }}</option> }
      </select>
    </label>
    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    @if (page(); as p) {
      <div class="scroll"><table>
        <thead><tr><th>Record</th><th>Cover type</th><th>Elevation (m)</th><th>Slope (°)</th><th>Distance to water (m)</th></tr></thead>
        <tbody>
          @for (r of p.items; track r.record_id) {
            <tr>
              <th scope="row"><a [routerLink]="['/records', r.record_id]">#{{ r.record_id }}</a></th>
              <td>{{ r.cover_name }}</td><td>{{ r.elevation }}</td><td>{{ r.slope }}</td><td>{{ r.distance_to_water }}</td>
            </tr>
          }
        </tbody>
      </table></div>
      <nav class="pager" aria-label="Pages">
        <button type="button" (click)="load(p.page - 1)" [disabled]="p.page <= 1">Previous</button>
        <span>Page {{ p.page }} of {{ pages(p) }} ({{ p.total }} records)</span>
        <button type="button" (click)="load(p.page + 1)" [disabled]="p.page >= pages(p)">Next</button>
      </nav>
    }
  `,
})
export class RecordsPage implements OnInit {
  private readonly api = inject(ApiService);
  readonly names = COVER_NAMES;
  readonly page = signal<Page<RecordSummary> | null>(null);
  readonly coverType = signal<number | null>(null);
  readonly error = signal('');

  ngOnInit(): void {
    this.load(1);
  }

  filter(value: number | null): void {
    this.coverType.set(value);
    this.load(1);
  }

  load(page: number): void {
    this.api.records(page, this.coverType()).subscribe({ next: p => this.page.set(p), error: e => this.error.set(errorMessage(e)) });
  }

  pages(p: Page<RecordSummary>): number {
    return Math.max(1, Math.ceil(p.total / p.per_page));
  }
}

/** Record detail: every column of one land cell, with a shortcut to predict it. */
@Component({
  selector: 'app-record-page',
  imports: [RouterLink],
  template: `
    <p><a routerLink="/records">← All records</a></p>
    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    @if (record(); as r) {
      <h1>Record #{{ r.record_id }}: {{ r.cover_name }}</h1>
      <a class="button primary" routerLink="/predict" [queryParams]="{ record: r.record_id }">Predict this record</a>
      <h2 id="columns">All columns (non-zero)</h2>
      <div class="scroll"><table>
        <tbody>
          @for (c of columns(); track c[0]) { <tr><th scope="row">{{ c[0] }}</th><td>{{ c[1] }}</td></tr> }
        </tbody>
      </table></div>
    }
  `,
})
export class RecordPage implements OnInit {
  private readonly api = inject(ApiService);
  readonly id = input.required<string>();
  readonly record = signal<RecordDetail | null>(null);
  readonly error = signal('');

  ngOnInit(): void {
    this.api.record(Number(this.id())).subscribe({ next: r => this.record.set(r), error: e => this.error.set(errorMessage(e)) });
  }

  /** Hide the 43 zero one-hot columns so the table stays readable. */
  columns(): [string, number][] {
    return Object.entries(this.record()?.columns ?? {}).filter(([, v]) => v !== 0);
  }
}
