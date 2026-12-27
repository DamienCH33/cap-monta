import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';

import { environment } from '../../../environments/environment';
import { Accommodation, AccommodationPage, JsonLdCollection } from '../models/accommodation';
import { SearchCriteria } from '../models/search-criteria';
import { Availability } from '../models/availability';
import { StaySuggestion } from '../models/stay-suggestion';

@Injectable({ providedIn: 'root' })
export class AccommodationService {
  private readonly http = inject(HttpClient);
  private readonly api = environment.apiUrl + '/api';

  search(criteria: SearchCriteria): Observable<Accommodation[]> {
    return this.http
      .get<JsonLdCollection<Accommodation>>(`${this.api}/accommodations`, {
        params: this.toParams(criteria),
        headers: { Accept: 'application/ld+json' },
      })
      .pipe(map((response) => response.member));
  }

  /** Les logements mis en avant sur l'accueil (parrainage), trois au plus. */
  featured(): Observable<Accommodation[]> {
    return this.http
      .get<JsonLdCollection<Accommodation>>(`${this.api}/featured-accommodations`, {
        headers: { Accept: 'application/ld+json' },
      })
      .pipe(map((response) => response.member));
  }

  searchPage(criteria: SearchCriteria): Observable<AccommodationPage> {
    return this.http
      .get<JsonLdCollection<Accommodation>>(`${this.api}/accommodations`, {
        params: this.toParams(criteria),
        headers: { Accept: 'application/ld+json' },
      })
      .pipe(
        map((response) => {
          const page = criteria.page ?? 1;

          return {
            items: response.member,
            total: response.totalItems ?? response.member.length,
            page,
            // Le lien « dernière page » de l'API donne le nombre de pages, sans dupliquer ici
            // la taille de page choisie côté Symfony.
            totalPages: pageNumberIn(response.view?.last) ?? page,
          };
        }),
      );
  }

  suggest(criteria: SearchCriteria): Observable<StaySuggestion[]> {
    const params = this.toParams({ ...criteria, order: undefined, page: undefined });

    return this.http
      .get<JsonLdCollection<StaySuggestion>>(`${this.api}/stay-suggestions`, {
        params,
        headers: { Accept: 'application/ld+json' },
      })
      .pipe(map((response) => response.member));
  }

  getBySlug(slug: string): Observable<Accommodation> {
    return this.http.get<Accommodation>(`${this.api}/accommodations/${encodeURIComponent(slug)}`, {
      headers: { Accept: 'application/ld+json' },
    });
  }

  getAvailability(slug: string): Observable<Availability> {
    return this.http.get<Availability>(
      `${this.api}/accommodations/${encodeURIComponent(slug)}/availability`,
      {
        headers: { Accept: 'application/ld+json' },
      },
    );
  }

  private toParams(criteria: SearchCriteria): HttpParams {
    let params = new HttpParams();

    if (criteria.arrival) {
      params = params.set('arrival', criteria.arrival);
    }
    if (criteria.departure) {
      params = params.set('departure', criteria.departure);
    }
    if (criteria.guests) {
      params = params.set('guests', criteria.guests);
    }
    if (criteria.pets) {
      params = params.set('pets', criteria.pets);
    }
    if (criteria.resort) {
      params = params.set('resort', criteria.resort);
    }
    for (const district of criteria.districts ?? []) {
      params = params.append('district[]', district);
    }
    for (const type of criteria.types ?? []) {
      params = params.append('type[]', type);
    }
    if (criteria.bedrooms) {
      params = params.set('bedrooms', criteria.bedrooms);
    }
    for (const amenity of criteria.amenities ?? []) {
      params = params.append('amenities[]', amenity);
    }
    if (criteria.order) {
      params = params.set('order', criteria.order);
    }
    if (criteria.page && criteria.page > 1) {
      params = params.set('page', criteria.page);
    }

    return params;
  }
}

/** Extrait le numéro de page d'un lien d'API du type « /api/accommodations?page=5 ». */
function pageNumberIn(url: string | undefined): number | null {
  if (!url) {
    return null;
  }

  const page = new URLSearchParams(url.split('?')[1] ?? '').get('page');

  return page ? Number(page) : null;
}
