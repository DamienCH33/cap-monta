/**
 * Le logo blanc des emails (public/email/logo.png), tiré de public/favicon.svg avant chaque build :
 * Gmail et Outlook n'affichent pas le SVG. Non versionné : le SVG reste la seule source.
 */
import { mkdir, readFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', 'public');
const svg = (await readFile(join(root, 'favicon.svg'), 'utf8')).replace(
  /stroke="#[0-9a-f]{6}"/i,
  'stroke="#ffffff"',
);

await mkdir(join(root, 'email'), { recursive: true });
// Affiché à 40 px : trois fois plus grand pour rester net sur un téléphone.
await sharp(Buffer.from(svg), { density: 600 })
  .resize(120, 120)
  .png()
  .toFile(join(root, 'email', 'logo.png'));
