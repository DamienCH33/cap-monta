import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';

import { apiErrorMessage } from '../../core/http/api-error';
import { AuthService } from '../../core/services/auth';
import { SeoService } from '../../core/services/seo';

/** Même règle que l'API : format français, ou international (propriétaire belge, néerlandais…). */
export const PHONE = /^(?:(?:\+33|0)\s*[1-9](?:[\s.-]*\d{2}){4}|\+[1-9](?:[\s.-]?\d){6,14})$/;

@Component({
  selector: 'cm-owner-profile',
  imports: [ReactiveFormsModule, RouterLink],
  templateUrl: './owner-profile.html',
  styleUrl: './owner-profile.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class OwnerProfile {
  private readonly auth = inject(AuthService);
  private readonly fb = inject(FormBuilder).nonNullable;

  readonly owner = this.auth.currentOwner;

  readonly profile = this.fb.group({
    displayName: [
      this.owner()?.displayName ?? '',
      [Validators.required, Validators.minLength(2), Validators.maxLength(80)],
    ],
    phone: [this.owner()?.phone ?? '', [Validators.pattern(PHONE)]],
    /** Accord retiré ou donné à tout moment, comme promis dans les conditions générales. */
    socialPhotos: [this.owner()?.socialPhotos ?? false],
  });

  readonly password = this.fb.group({
    currentPassword: ['', [Validators.required]],
    newPassword: ['', [Validators.required, Validators.minLength(10)]],
  });

  readonly profileState = signal<'idle' | 'saving' | 'saved'>('idle');
  readonly profileError = signal<string | null>(null);
  readonly profileSubmitted = signal(false);

  readonly deletion = this.fb.group({ password: ['', [Validators.required]] });
  readonly deleteOpen = signal(false);
  readonly deleting = signal(false);
  readonly deleteError = signal<string | null>(null);
  private readonly router = inject(Router);

  readonly passwordState = signal<'idle' | 'saving' | 'saved'>('idle');
  readonly passwordError = signal<string | null>(null);
  readonly passwordSubmitted = signal(false);

  constructor() {
    inject(SeoService).apply({
      title: $localize`:@@owner.profile.title:Mon profil`,
      description: $localize`:@@owner.profile.seo-description:Nom affiché, téléphone et mot de passe du compte propriétaire.`,
      path: '/mon-espace/profil',
      noindex: true,
    });
  }

  saveProfile(): void {
    this.profileSubmitted.set(true);
    this.profile.markAllAsTouched();

    if (this.profile.invalid || 'saving' === this.profileState()) {
      return;
    }

    this.profileState.set('saving');
    this.profileError.set(null);

    this.auth.updateProfile(this.profile.getRawValue()).subscribe({
      next: (owner) => {
        this.profile.setValue({
          displayName: owner.displayName,
          phone: owner.phone ?? '',
          socialPhotos: owner.socialPhotos,
        });
        this.profile.markAsPristine();
        this.profileState.set('saved');
      },
      error: (error: HttpErrorResponse) => {
        this.profileState.set('idle');
        this.profileError.set(apiErrorMessage(error));
      },
    });
  }

  savePassword(): void {
    this.passwordSubmitted.set(true);
    this.password.markAllAsTouched();

    if (this.password.invalid || 'saving' === this.passwordState()) {
      return;
    }

    this.passwordState.set('saving');
    this.passwordError.set(null);

    const { currentPassword, newPassword } = this.password.getRawValue();

    this.auth.changePassword(currentPassword, newPassword).subscribe({
      next: () => {
        this.password.reset();
        this.passwordSubmitted.set(false);
        this.passwordState.set('saved');
      },
      error: (error: HttpErrorResponse) => {
        this.passwordState.set('idle');
        this.passwordError.set(apiErrorMessage(error));
      },
    });
  }

  /** Droit à l'effacement : tout part, puis retour à l'accueil, déconnecté. */
  deleteAccount(): void {
    if (this.deletion.invalid || this.deleting()) {
      return;
    }

    this.deleting.set(true);
    this.deleteError.set(null);

    this.auth.deleteAccount(this.deletion.getRawValue().password).subscribe({
      next: () => void this.router.navigateByUrl('/'),
      error: (error: HttpErrorResponse) => {
        this.deleting.set(false);
        this.deleteError.set(
          409 === error.status
            ? ((error.error as { detail?: string } | null)?.detail ?? apiErrorMessage(error))
            : apiErrorMessage(error),
        );
      },
    });
  }

  /** Le message « enregistré » disparaît dès qu'on retouche le formulaire. */
  edited(form: 'profile' | 'password'): void {
    if ('profile' === form && 'saved' === this.profileState()) {
      this.profileState.set('idle');
    }
    if ('password' === form && 'saved' === this.passwordState()) {
      this.passwordState.set('idle');
    }
  }

  showProfileError(field: 'displayName' | 'phone'): boolean {
    const control = this.profile.controls[field];

    return control.invalid && (control.touched || this.profileSubmitted());
  }

  showPasswordError(field: 'currentPassword' | 'newPassword'): boolean {
    const control = this.password.controls[field];

    return control.invalid && (control.touched || this.passwordSubmitted());
  }
}
