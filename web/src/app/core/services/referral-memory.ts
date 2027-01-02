import { isPlatformBrowser } from '@angular/common';
import { inject, Injectable, PLATFORM_ID } from '@angular/core';
import { convertToParamMap } from '@angular/router';

import { referrerFromQuery } from '../models/referral';

const KEY = 'cap-monta.parrain';
/** Le temps de réfléchir, d'en parler, de préparer ses photos. */
const DAYS = 30;

/**
 * Le lien d'un propriétaire, retenu sur cet appareil : l'invité visite souvent le site avant de
 * s'inscrire, ou revient quelques jours plus tard. Sans cela, ni lui ni son parrain n'auraient
 * la mise en avant promise. Le dernier lien ouvert l'emporte ; effacé une fois le compte créé.
 */
@Injectable({ providedIn: 'root' })
export class ReferralMemory {
  private readonly isBrowser = isPlatformBrowser(inject(PLATFORM_ID));

  remember(code: string): void {
    this.attempt(() =>
      localStorage.setItem(KEY, JSON.stringify({ code, until: Date.now() + DAYS * 86_400_000 })),
    );
  }

  recall(): string | null {
    return (
      this.attempt(() => {
        const stored = JSON.parse(localStorage.getItem(KEY) ?? 'null') as {
          code?: unknown;
          until?: unknown;
        } | null;

        if (null === stored) {
          return null;
        }
        if ('number' !== typeof stored.until || stored.until < Date.now()) {
          localStorage.removeItem(KEY);
          return null;
        }

        // Relu comme s'il venait du lien : un stockage trafiqué ne passe pas.
        return referrerFromQuery(convertToParamMap({ parrain: String(stored.code) }));
      }) ?? null
    );
  }

  forget(): void {
    this.attempt(() => localStorage.removeItem(KEY));
  }

  /** Navigation privée, stockage refusé ou illisible : le lien vaut alors pour cette page. */
  private attempt<T>(action: () => T): T | null {
    if (!this.isBrowser) {
      return null;
    }

    try {
      return action();
    } catch {
      return null;
    }
  }
}
