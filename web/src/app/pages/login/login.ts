import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';

import { AuthService } from '../../core/services/auth';
import { SeoService } from '../../core/services/seo';

@Component({
  selector: 'cm-login',
  imports: [ReactiveFormsModule, RouterLink],
  templateUrl: './login.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class Login {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  private readonly emailInput = viewChild.required<ElementRef<HTMLInputElement>>('emailInput');

  readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });

  readonly submitting = signal(false);
  readonly failed = signal(false);
  /** Cinq essais ratés en un quart d'heure : l'API bloque, même avec le bon mot de passe. */
  readonly throttled = signal(false);
  /** Le site ne répond pas (panne, réseau coupé) : le mot de passe n'y est pour rien. */
  readonly unavailable = signal(false);

  /** Passe à vrai à la première tentative : avant, on n'accuse personne. */
  readonly submitted = signal(false);

  readonly redirected = null !== this.route.snapshot.queryParamMap.get('suite');
  readonly passwordChanged = 'ok' === this.route.snapshot.queryParamMap.get('motdepasse');

  /** Posé par le lien de vérification reçu par email : « ok » ou « lien-invalide ». */
  readonly verification = this.route.snapshot.queryParamMap.get('verification');

  constructor() {
    inject(SeoService).apply({
      title: $localize`:@@owner.entry.seo-login-title:Connexion propriétaire`,
      description: $localize`:@@owner.entry.seo-login-description:Accédez à votre espace pour gérer votre calendrier et vos tarifs.`,
      path: '/connexion',
      noindex: true,
    });
  }

  submit(): void {
    this.submitted.set(true);
    this.form.markAllAsTouched();

    if (this.form.invalid || this.submitting()) {
      return;
    }

    this.submitting.set(true);
    this.failed.set(false);

    const { email, password } = this.form.getRawValue();

    this.auth.login(email, password).subscribe({
      next: () => {
        void this.router
          .navigateByUrl(this.nextUrl())
          .catch(() => this.router.navigateByUrl('/mon-espace'));
      },
      error: (error: HttpErrorResponse) => {
        this.submitting.set(false);
        this.failed.set(true);
        this.throttled.set(429 === error.status);
        this.unavailable.set(0 === error.status || error.status >= 500);
        this.emailInput().nativeElement.focus();
      },
    });
  }

  showError(field: 'email' | 'password'): boolean {
    const control = this.form.controls[field];

    return control.invalid && (control.touched || this.submitted());
  }

  /** Une page du site seulement : « //ailleurs.fr » ou une adresse complète sont ignorés. */
  private nextUrl(): string {
    const next = this.route.snapshot.queryParamMap.get('suite') ?? '';

    return next.startsWith('/') && !next.startsWith('//') && !next.startsWith('/\\')
      ? next
      : '/mon-espace';
  }
}
