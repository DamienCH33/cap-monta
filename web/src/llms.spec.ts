import { APP_PATHS } from './app/app.paths';
import { llmsText } from './llms';

describe('llmsText', () => {
  it('ne donne que des adresses que le site sait ouvrir', () => {
    const text = llmsText('https://exemple.fr');
    const paths = [...text.matchAll(/\(https:\/\/exemple\.fr\/([^)]*)\)/g)]
      .map((match) => match[1])
      .filter((path) => !/^(en|nl|de)\/$/.test(path));

    expect(paths.length).toBe(6);
    for (const path of paths) {
      expect(APP_PATHS).toContain(path);
    }
  });
});
