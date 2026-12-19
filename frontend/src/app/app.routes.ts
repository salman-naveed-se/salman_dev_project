import { Routes } from '@angular/router';
import { authGuard } from './core/auth.service';
import { LoginPage, RegisterPage, SubmissionsPage } from './pages/account.page';
import { CatalogPage, CoverTypePage } from './pages/catalog.page';
import { PredictPage } from './pages/predict.page';
import { RecordPage, RecordsPage } from './pages/records.page';
import { ResultsPage } from './pages/results.page';

export const routes: Routes = [
  { path: '', component: ResultsPage, title: 'Forest Cover Type Research' },
  { path: 'catalog', component: CatalogPage, title: 'Cover type catalog' },
  { path: 'catalog/:id', component: CoverTypePage, title: 'Cover type' },
  { path: 'records', component: RecordsPage, title: 'Dataset records' },
  { path: 'records/:id', component: RecordPage, title: 'Record' },
  { path: 'predict', component: PredictPage, title: 'Predict a cover type' },
  { path: 'login', component: LoginPage, title: 'Log in' },
  { path: 'register', component: RegisterPage, title: 'Register' },
  { path: 'submissions', component: SubmissionsPage, canActivate: [authGuard], title: 'My submissions' },
  { path: '**', redirectTo: '' },
];
