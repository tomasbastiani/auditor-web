// Debe importarse antes que 'playwright'.
// Los navegadores se guardan dentro del proyecto (worker/.browsers): evita rutas de usuario
// con caracteres no ASCII, que se corrompen cuando PHP lanza este proceso en Windows.
import path from 'node:path';
import fs from 'node:fs';
import { fileURLToPath } from 'node:url';

const here = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const local = path.join(here, '.browsers');
if (!process.env.PLAYWRIGHT_BROWSERS_PATH && fs.existsSync(local)) {
  process.env.PLAYWRIGHT_BROWSERS_PATH = local;
}
