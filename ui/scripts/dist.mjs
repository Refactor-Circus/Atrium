// Atrium's prebuilt front end (AC 2, AC 8): the Nuxt client build, copied to
// the committed `dist/`, and the class list of its stylesheet, copied to the
// SDK's `css/core-classes.css` (v2 D-084).
//
//   pnpm -C ui build          node scripts/dist.mjs           build and copy (commit the result)
//   pnpm -C ui dist:check     node scripts/dist.mjs --check   build into a temp folder and compare
//
// `--check` fails, and changes nothing, when:
// - the fresh build differs from `dist/` (or `core-classes.css`) in any file
//   name or content: the build is deterministic (pinned Node and pnpm, the
//   lockfile, content-hashed file names), so a difference is a stale commit;
// - `build.json`'s hash is not that of the sources it lists (D-085), a file
//   it names is missing, or a name is not content-hashed (`_nuxt/…{hash}.js`);
// - the entry script's gzip size exceeds 1.5x that of the v2.0.0 entry,
//   committed as `tests/Fixtures/v2-entry` (D-013).

import { execFileSync } from 'node:child_process'
import { cpSync, existsSync, mkdtempSync, readdirSync, readFileSync, rmSync, statSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, relative, sep } from 'node:path'
import { fileURLToPath } from 'node:url'
import { gzipSync } from 'node:zlib'
import { hashInputs } from '../sdk/vite/index.mjs'

const ui = fileURLToPath(new URL('..', import.meta.url))
const app = join(ui, 'app')
const dist = join(ui, '..', 'dist')
const coreClasses = join(ui, 'sdk/css/core-classes.css')
const baselineDir = join(ui, '..', 'tests/Fixtures/v2-entry')
const HASHED = /^_nuxt\/(?:[\w-]+\.)?[\w-]{8}\.(?:js|css)$/

/** Runs `nuxt build`; returns the client build's folder and the class list beside it. */
function buildNuxt() {
  execFileSync(process.execPath, [join(app, 'node_modules/nuxt/bin/nuxt.mjs'), 'build'], {
    cwd: app,
    stdio: 'inherit',
    env: { ...process.env, NODE_ENV: 'production' }
  })

  const client = join(app, '.nuxt/dist/client')
  const classes = join(app, '.nuxt/dist/core-classes.css')

  if (!existsSync(join(client, 'build.json')) || !existsSync(classes)) {
    throw new Error(`[dist] The Nuxt build wrote no build.json or core-classes.css under ${join(app, '.nuxt/dist')}.`)
  }

  return { client, classes }
}

/** Every file under `root`, by its path relative to it, sorted. */
function files(root) {
  const found = []
  const walk = (folder) => {
    for (const entry of readdirSync(folder)) {
      const path = join(folder, entry)

      if (statSync(path).isDirectory()) {
        walk(path)
      } else {
        found.push(relative(root, path).split(sep).join('/'))
      }
    }
  }

  if (existsSync(root)) {
    walk(root)
  }

  return found.sort()
}

/** The differences between two folders: files only in one, and files whose contents differ. */
function diff(expected, actual) {
  const before = new Set(files(expected))
  const after = new Set(files(actual))
  const problems = []

  for (const file of before) {
    if (!after.has(file)) {
      problems.push(`only in the fresh build: ${file}`)
    } else if (!readFileSync(join(expected, file)).equals(readFileSync(join(actual, file)))) {
      problems.push(`differs: ${file}`)
    }
  }

  for (const file of after) {
    if (!before.has(file)) {
      problems.push(`only in dist/: ${file}`)
    }
  }

  // A renamed chunk (one file only in each build) is usually one changed
  // line: say where, so a build that differs only on another machine can be
  // traced without its output.
  const fresh = [...before].filter((file) => !after.has(file))
  const committed = [...after].filter((file) => !before.has(file))

  if (fresh.length === 1 && committed.length === 1) {
    problems.push(firstDifference(readFileSync(join(expected, fresh[0]), 'utf8'), readFileSync(join(actual, committed[0]), 'utf8')))
  }

  return problems
}

/** Where two texts first differ, with a little context from each. */
function firstDifference(fresh, committed) {
  let at = 0

  while (at < fresh.length && fresh[at] === committed[at]) {
    at++
  }

  const start = Math.max(0, at - 120)

  return `first difference at byte ${at}:\n    fresh:     ${JSON.stringify(fresh.slice(start, at + 240))}\n    committed: ${JSON.stringify(committed.slice(start, at + 240))}`
}

/** What is wrong with a build's `build.json`: its sources hash, its files and their names. */
function manifestProblems(folder) {
  const info = JSON.parse(readFileSync(join(folder, 'build.json'), 'utf8'))
  const listed = [info.entry.script, ...info.entry.styles, ...Object.values(info.imports)]
  const problems = []

  if (info.hash !== hashInputs(ui, info.inputs)) {
    problems.push('build.json\'s hash is not that of its sources (D-085)')
  }

  for (const file of listed) {
    if (!existsSync(join(folder, file))) {
      problems.push(`build.json names a missing file: ${file}`)
    } else if (!HASHED.test(file)) {
      problems.push(`not content-hashed: ${file}`)
    }
  }

  return problems
}

/** The entry-size gate (D-013): the entry's gzip size against 1.5x the v2.0.0 entry's. */
function sizeProblems(folder) {
  const baseline = JSON.parse(readFileSync(join(baselineDir, 'baseline.json'), 'utf8'))
  const gzip = file => gzipSync(readFileSync(file), { level: 9 }).length
  const entry = gzip(join(folder, JSON.parse(readFileSync(join(folder, 'build.json'), 'utf8')).entry.script))
  const limit = Math.floor(gzip(join(baselineDir, baseline.file)) * baseline.max_ratio)

  console.log(`[dist] entry script: ${entry} bytes gzipped (budget ${limit})`)

  return entry > limit ? [`the entry script is ${entry} bytes gzipped, over the ${limit}-byte budget (1.5x v2.0.0, D-013)`] : []
}

const built = buildNuxt()

if (process.argv.includes('--check')) {
  const temp = mkdtempSync(join(tmpdir(), 'atrium-dist-'))

  try {
    cpSync(built.client, join(temp, 'dist'), { recursive: true })
    cpSync(built.classes, join(temp, 'core-classes.css'))

    const problems = [
      ...diff(join(temp, 'dist'), dist),
      ...(readFileSync(join(temp, 'core-classes.css')).equals(readFileSync(coreClasses)) ? [] : ['differs: ui/sdk/css/core-classes.css']),
      ...manifestProblems(dist),
      ...sizeProblems(join(temp, 'dist'))
    ]

    if (problems.length > 0) {
      console.error(`[dist] dist/ does not match a fresh build: run \`pnpm -C ui build\` and commit the result.\n  ${problems.join('\n  ')}`)
      process.exitCode = 1
    } else {
      console.log('[dist] dist/ matches a fresh build')
    }
  } finally {
    rmSync(temp, { recursive: true, force: true })
  }
} else {
  rmSync(dist, { recursive: true, force: true })
  cpSync(built.client, dist, { recursive: true })
  cpSync(built.classes, coreClasses)

  const problems = [...manifestProblems(dist), ...sizeProblems(dist)]

  if (problems.length > 0) {
    console.error(`[dist] ${problems.join('\n  ')}`)
    process.exitCode = 1
  }
}
