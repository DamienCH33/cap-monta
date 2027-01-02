import { currentLang } from './lang';

/** « 1 février » s'écrit « 1er février » : ni Angular ni Intl ne le font. Français seulement. */
export function firstOfMonth(text: string): string {
  return 'fr' === currentLang() ? text.replace(/(?<!\d)1(?=\s\p{L})/u, '1er') : text;
}
