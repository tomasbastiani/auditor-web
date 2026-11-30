// Parser mínimo de argumentos --clave=valor
export function parseArgs(argv = process.argv.slice(2)) {
  const out = {};
  for (const arg of argv) {
    const m = arg.match(/^--([^=]+)(?:=(.*))?$/s);
    if (m) out[m[1]] = m[2] === undefined ? true : m[2];
  }
  return out;
}

export function fail(outDir, code, message, exitCode = 1, fs = null) {
  const payload = JSON.stringify({ ok: false, error_code: code, message }, null, 2);
  if (outDir && fs) {
    try {
      fs.mkdirSync(outDir, { recursive: true });
      fs.writeFileSync(`${outDir}/error.json`, payload);
    } catch {
      // ignorar
    }
  }
  process.stderr.write(payload + '\n');
  process.exit(exitCode);
}
