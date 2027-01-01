import { Location } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { NavigationEnd, Router, RouterLink } from '@angular/router';
import { filter } from 'rxjs';

import { environment } from '../../../environments/environment';
import { AuthService } from '../../core/services/auth';
import { Favorites } from '../../core/services/favorites';
import { GuestRequests } from '../../core/services/guest-requests';
import { Icon } from '../../shared/icon/icon';
import { LangSwitch } from '../../shared/lang-switch/lang-switch';

@Component({
  selector: 'cm-header',
  imports: [Icon, LangSwitch, RouterLink],
  templateUrl: './header.html',
  styleUrl: './header.scss',
  host: { '(document:keydown.escape)': 'menuOpen.set(false)' },
})
export class Header {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  readonly owner = this.auth.currentOwner;
  readonly sessionChecked = this.auth.sessionChecked;
  /** Demandes envoyées depuis ce navigateur : le lien « Mes demandes » apparaît. */
  readonly guestRequests = inject(GuestRequests).list;
  readonly favoriteCount = inject(Favorites).count;
  /** Page de dons (Ko-fi) : le lien n'apparaît que si elle est renseignée. */
  readonly supportUrl = environment.supportUrl;
  /** Compte Instagram : l'icône n'apparaît que s'il est renseigné. */
  readonly instagramUrl = environment.instagramUrl;

  /** Sur téléphone, les liens sont repliés derrière le bouton « Menu ». */
  readonly menuOpen = signal(false);

  /**
   * Sur l'accueil, la barre se pose sur la photo d'ouverture, en blanc et sans fond. L'adresse
   * vient de Location : au démarrage, `router.url` vaut toujours « / », et chaque page remontait
   * de la hauteur de la barre avant de redescendre.
   */
  readonly overHero = signal(this.isHome(inject(Location).path()));

  constructor() {
    this.auth.restore({ ifKnown: true }).subscribe({ error: () => undefined });

    // Un lien suivi referme le menu : la page suivante s'affiche en entier.
    this.router.events
      .pipe(
        filter((event) => event instanceof NavigationEnd),
        takeUntilDestroyed(),
      )
      .subscribe((event) => {
        this.menuOpen.set(false);
        this.overHero.set(this.isHome((event as NavigationEnd).urlAfterRedirects));
      });
  }

  private isHome(url: string): boolean {
    return ['', '/'].includes(url.split(/[?#]/)[0]);
  }

  toggleMenu(): void {
    this.menuOpen.update((open) => !open);
  }

  logout(): void {
    this.menuOpen.set(false);
    this.auth.logout().subscribe({
      complete: () => void this.router.navigateByUrl('/'),
      error: () => void this.router.navigateByUrl('/'),
    });
  }
}
