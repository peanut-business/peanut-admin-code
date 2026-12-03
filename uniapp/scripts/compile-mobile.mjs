import { spawn } from 'node:child_process'
import { cpSync, mkdtempSync, readdirSync, realpathSync, rmSync, statSync, symlinkSync } from 'node:fs'
import { createRequire } from 'node:module'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { parseArgs } from 'node:util'
import { prepareModulePages } from './prepare-module-pages.mjs'

const require = createRequire(import.meta.url)
const projectRoot = fileURLToPath(new URL('..', import.meta.url))
const [command, platform, ...args] = process.argv.slice(2)
const development = command === 'dev'
if (!['dev', 'build'].includes(command) || !['h5', 'mp-weixin'].includes(platform)) {
  throw new Error('Usage: node scripts/compile-mobile.mjs <dev|build> <h5|mp-weixin>')
}

const { values } = parseArgs({ args, options: {
  outDir: { type: 'string' },
  host: { type: 'string' },
  port: { type: 'string' },
} })
const output = resolve(projectRoot, values.outDir ?? `dist/${development ? 'dev' : 'build'}/${platform}`)
const entry = resolve(output, platform === 'h5' ? 'index.html' : 'app.json')
const previousEntry = statSync(entry, { throwIfNoEntry: false })
const compiler = resolve(dirname(require.resolve('@dcloudio/vite-plugin-uni/package.json')), 'bin/uni.js')
const input = development ? projectRoot : mkdtempSync(join(realpathSync(tmpdir()), 'peanut-mobile-'))

try {
  if (!development) {
    const ignored = new Set(['node_modules', 'dist', 'unpackage', '.hbuilderx', '.git', 'tests'])
    for (const file of readdirSync(projectRoot)) {
      if (!ignored.has(file)) cpSync(resolve(projectRoot, file), resolve(input, file), { recursive: true })
    }
    symlinkSync(resolve(projectRoot, 'node_modules'), resolve(input, 'node_modules'), 'dir')
  }
  await prepareModulePages(development, input)
  const compilerArguments = [compiler, ...(development ? [] : ['build']), '-p', platform]
  if (values.host) compilerArguments.push('--host', values.host)
  if (values.port) compilerArguments.push('--port', values.port)
  const child = spawn(process.execPath, compilerArguments, {
    cwd: input,
    env: {
      ...process.env,
      UNI_APP_X: 'true',
      UNI_PROJECT_TYPE: 'cli',
      UNI_INPUT_DIR: input,
      UNI_OUTPUT_DIR: output,
    },
    stdio: 'inherit',
  })
  for (const signal of ['SIGINT', 'SIGTERM']) {
    process.once(signal, () => child.kill(signal))
  }
  const exit = await new Promise((accept, reject) => {
    child.once('error', reject)
    child.once('close', (code) => accept(code ?? 1))
  })
  if (exit !== 0) process.exitCode = exit
  else if (!development) {
    const built = statSync(entry, { throwIfNoEntry: false })
    if (!built?.isFile() || built.mtimeMs === previousEntry?.mtimeMs) {
      throw new Error(`uni-app x did not produce the ${platform} entry in ${output}`)
    }
  }
} finally {
  if (!development) rmSync(input, { recursive: true, force: true })
}
