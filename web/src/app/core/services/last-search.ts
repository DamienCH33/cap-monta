import { Injectable } from '@angular/core';
import { Params } from '@angular/router';

/**
 * La dernière recherche, filtres compris, pour « Retour aux résultats » : les fiches ne portent
 * plus les filtres dans leur adresse. En mémoire seulement : un rechargement l'oublie, et le
 * retour ne garde alors que les dates et les voyageurs.
 */
@Injectable({ providedIn: 'root' })
export class LastSearch {
  private last: Params | null = null;

  remember(params: Params): void {
    this.last = params;
  }

  get params(): Params | null {
    return this.last;
  }
}
