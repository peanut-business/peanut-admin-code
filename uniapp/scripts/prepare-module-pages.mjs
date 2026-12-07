import { existsSync, mkdirSync, readFileSync, readdirSync, realpathSync, unlinkSync, writeFileSync } from 'node:fs'
import { dirname, relative, resolve, sep } from 'node:path'
import { fileURLToPath } from 'node:url'
import { moduleFrontendEntries } from '../../scripts/module-frontend-entries.mjs'

const root = fileURLToPath(new URL('..', import.meta.url))
const marker = '<!-- Generated Module page: '

function writeChanged(path, content) {
  if (existsSync(path) && readFileSync(path, 'utf8') === content) return
  mkdirSync(dirname(path), { recursive: true })
  writeFileSync(path, content)
}

function generatedPages(directory) {
  if (!existsSync(directory)) return []
  return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const path = resolve(directory, entry.name)
    if (entry.isDirectory()) return generatedPages(path)
    if (!entry.isFile() || !path.endsWith('.uvue')) return []
    const content = readFileSync(path, 'utf8')
    if (!content.startsWith(marker)) return []
    return [path]
  })
}

export async function prepareModulePages(development = false, output = root) {
  const pages = JSON.parse(readFileSync(resolve(root, 'pages.base.json'), 'utf8'))
  const paths = new Set(pages.pages.map(({ path }) => path))
  const adapters = new Map()
  const slots = new Map()
  for (const entry of moduleFrontendEntries(resolve(root, '..'), 'uniapp', development)) {
    const { loadConfigFromFile } = await import('vite')
    const configEnv = development ? { command: 'serve', mode: 'development' } : { command: 'build', mode: 'production' }
    const loaded = await loadConfigFromFile(configEnv, entry, root)
    if (!loaded) throw new Error(`Module contribution cannot be loaded: ${entry}`)
    const contribution = loaded.config
    const sourceFile = (component) => {
      const source = resolve(dirname(entry), component)
      const local = relative(dirname(entry), source)
      if (local.startsWith('..') || !source.endsWith('.uvue') || !existsSync(source) || realpathSync(source) !== source) {
        throw new Error(`Module component is unavailable: ${source}`)
      }
      return source
    }
    for (const { component, ...page } of contribution.pages ?? []) {
      const source = sourceFile(component)
      if (!/^(?:pages|packages\/pages)\/[a-z0-9_/-]+$/.test(page.path) || paths.has(page.path)) {
        throw new Error(`Module page path is invalid or duplicated: ${page.path}`)
      }
      paths.add(page.path)
      const target = resolve(output, `${page.path}.uvue`)
      const sourcePath = relative(root, source).split(sep).join('/')
      adapters.set(target, `${marker}${sourcePath} -->\n${readFileSync(source, 'utf8')}`)
      pages.pages.push(page)
    }
    for (const [name, component] of Object.entries(contribution.slots ?? {})) {
      if (!/^[a-z][a-z0-9-]*$/.test(name) || slots.has(name)) {
        throw new Error(`Module slot name is invalid or duplicated: ${name}`)
      }
      slots.set(name, relative(root, sourceFile(component)).split(sep).join('/'))
    }
  }

  const previous = new Set([...generatedPages(resolve(output, 'pages')), ...generatedPages(resolve(output, 'packages/pages'))])
  for (const target of adapters.keys()) {
    if (existsSync(target) && !previous.has(target)) {
      throw new Error(`Module page conflicts with application source: ${target}`)
    }
  }
  for (const path of previous) if (!adapters.has(path)) unlinkSync(path)
  for (const [path, source] of adapters) writeChanged(path, source)
  writeChanged(resolve(output, 'pages.json'), `${JSON.stringify(pages, null, 2)}\n`)
  writeChanged(resolve(output, 'src/generated/module-pages.ts'),
    `// Generated from selected Module contributions.\nexport const modulePages: string[] = ${JSON.stringify([...paths])}\n`)
  const imports = [...slots.values()].map((source, index) => `import Slot${index} from '@/${source}'`).join('\n')
  const children = [...slots.keys()].map((name, index) => `    <Slot${index} v-if="name === '${name}'" />`).join('\n')
  writeChanged(resolve(output, 'src/generated/ModuleSlot.uvue'),
    `<!-- Generated from selected Module contributions. -->\n<template>\n  <view>\n${children}\n  </view>\n</template>\n<script setup lang="ts">\n${imports}\ndefineProps<{ name: string }>()\n</script>\n`)
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  await prepareModulePages(process.argv.includes('--development'))
}
