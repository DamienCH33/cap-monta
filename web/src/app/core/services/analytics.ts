import { isPlatformBrowser } from '@angular/common';
import { DestroyRef, inject, Injectable, PLATFORM_ID } from '@angular/core';
import { NavigationEnd, Router } from '@angular/router';
import { filter } from 'rxjs';

type UmamiPayload = Record<string, unknown>;

interface Umami {
  track(event?: string | ((props: UmamiPayload) => UmamiPayload), data?: UmamiPayload): void;
}

declare global {
  interface Window {
    umami?: Umami;
  }
}

/**
 * Mesure d'audience Umami : sans cookie, donc sans bandeau de consentement.
 *
 * Le script (index.html) ne compte rien tout seul (data-auto-track="false") : c'est ce
 * service qui envoie chaque page vue, avec une adresse nettoyée. Les liens personnels (suivi
 * d'une demande /demande/<jeton>, alerte /alerte/<clé>, rappel /calendrier-a-jour/<clé>) et les paramètres (?token=…, dates,
 * voyageurs) ne sortent jamais du site. Ne compte qu'en ligne : data-domains écarte localhost.
 */
@Injectable({ providedIn: 'root' })
export class Analytics {
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);
  private readonly isBrowser = isPlatformBrowser(inject(PLATFORM_ID));

  /** Branché une fois, au démarrage de l'application. */
  start(): void {
    if (!this.isBrowser) {
      return;
    }

    const subscription = this.router.events
      .pipe(filter((event): event is NavigationEnd => event instanceof NavigationEnd))
      .subscribe((event) => this.send(Analytics.cleanPath(event.urlAfterRedirects)));
    this.destroyRef.onDestroy(() => subscription.unsubscribe());
  }

  /** Un événement nommé (« demande-envoyee »…), sans aucune donnée personnelle. */
  event(name: string, data?: Record<string, string | number | boolean>): void {
    if (this.isBrowser) {
      // « track(nom) » joindrait l'adresse complète de la page, donc la clé d'un lien personnel.
      this.send(Analytics.cleanPath(this.router.url), { name, data });
    }
  }

  /** « /en/demande/3fa9…?x=1#y » → « /en/demande/:lien », de même pour les autres liens signés. */
  static cleanPath(url: string): string {
    const path = url.split(/[?#]/)[0] || '/';

    return path
      .replace(/\/demande\/[^/]+/, '/demande/:lien')
      .replace(/\/alerte\/[^/]+/, '/alerte/:lien')
      .replace(/\/calendrier-a-jour\/[^/]+/, '/calendrier-a-jour/:lien');
  }

  /** Le seul chemin vers Umami : pages vues et événements partent avec une adresse nettoyée. */
  private send(path: string, event: UmamiPayload = {}): void {
    this.whenReady((umami) =>
      umami.track((props) => ({
        ...props,
        ...event,
        url: path,
        referrer: Analytics.referrer(props['referrer']),
      })),
    );
  }

  /** Le référent garde seulement le site d'origine : jamais un lien personnel d'un autre site. */
  private static referrer(value: unknown): string {
    if ('string' !== typeof value || '' === value) {
      return '';
    }

    try {
      return new URL(value).origin;
    } catch {
      return '';
    }
  }

  /** Le script est chargé en « defer » : la première page peut arriver avant lui. */
  private whenReady(send: (umami: Umami) => void, attempt = 0): void {
    const umami = window.umami;

    if (umami) {
      send(umami);
    } else if (attempt < 20) {
      setTimeout(() => this.whenReady(send, attempt + 1), 250);
    }
  }
}
