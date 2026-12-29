import { writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { createContentLoader, defineConfig, type DefaultTheme, type SiteConfig } from 'vitepress'

const repo = 'https://github.com/plumberphp/result-php'
const site = 'https://result-php.plumberphp.dev'
const packagist = 'https://packagist.org/packages/plumberphp/result-php'

export default defineConfig({
  title: 'result-php',
  description: 'Typed Result<T, E> for PHP 8.5: generator do-notation, #[\\NoDiscard], enum and class errors, generics for PHPStan and Mago.',
  base: '/', // GitHub Pages custom domain: https://result-php.plumberphp.dev/
  lang: 'en-US',
  cleanUrls: true,
  lastUpdated: true,
  srcExclude: ['README.md'],
  sitemap: { hostname: site },
  buildEnd: writeLlmsTxt,
  head: [
    ['link', { rel: 'icon', type: 'image/svg+xml', href: '/logo.svg' }],
    ['meta', { name: 'theme-color', content: '#7c3aed' }],
    ['meta', { property: 'og:title', content: 'result-php' }],
    ['meta', { property: 'og:description', content: 'Typed Result<T, E> for PHP 8.5' }],
  ],
  markdown: {
    theme: { light: 'github-light', dark: 'github-dark' },
    lineNumbers: true,
  },
  themeConfig: {
    nav: [
      { text: 'Guide', link: '/guide/getting-started', activeMatch: '/guide/' },
      { text: 'Recipes', link: '/recipes/forms', activeMatch: '/recipes/' },
      { text: 'API', link: '/reference/api', activeMatch: '/reference/' },
      { text: 'Slides', link: 'https://result-php.plumberphp.dev/slides/' },
      { text: 'Packagist', link: packagist },
      { text: 'result-ts', link: 'https://result-ts.dev/' },
    ],
    sidebar: {
      '/guide/': [
        {
          text: 'Guide',
          items: [
            { text: 'Getting started', link: '/guide/getting-started' },
            { text: 'Why Result', link: '/guide/why' },
            { text: 'Errors: enums and classes', link: '/guide/errors' },
            { text: 'Generators', link: '/guide/generators' },
            { text: 'Interop', link: '/guide/interop' },
            { text: 'Static analysis', link: '/guide/static-analysis' },
            { text: 'Testing', link: '/guide/testing' },
            { text: 'Troubleshooting', link: '/guide/troubleshooting' },
            { text: 'Coming from result-ts', link: '/guide/from-result-ts' },
            { text: 'AI agent skill', link: '/guide/agent-skill' },
          ],
        },
      ],
      '/recipes/': [
        {
          text: 'Recipes',
          items: [
            { text: 'Form validation & controllers', link: '/recipes/forms' },
            { text: 'HTTP client', link: '/recipes/http' },
            { text: 'File management', link: '/recipes/files' },
            { text: 'Database transaction', link: '/recipes/transaction' },
            { text: 'Database layer', link: '/recipes/database' },
            { text: 'State machine', link: '/recipes/state-machine' },
            { text: 'Queues and worker processes', link: '/recipes/queue' },
          ],
        },
      ],
      '/reference/': [
        {
          text: 'Reference',
          items: [
            { text: 'API', link: '/reference/api' },
            { text: 'Release history', link: '/reference/releases' },
            { text: 'Compatibility', link: '/reference/compatibility' },
            { text: 'Performance', link: '/reference/performance' },
          ],
        },
      ],
    },
    logo: '/logo.svg',
    socialLinks: [{ icon: 'github', link: repo }],
    editLink: { pattern: `${repo}/edit/main/docs/:path`, text: 'Edit this page on GitHub' },
    search: { provider: 'local' },
    outline: { level: [2, 3] },
    footer: { message: 'Released under the MIT License.', copyright: 'Copyright © 2026 Nandor Dudas' },
  },
})

/** `llms.txt` (https://llmstxt.org): the sidebar's pages with their descriptions, for AI tools. */
async function writeLlmsTxt({ outDir, site: { title, description, themeConfig } }: SiteConfig) {
  const pages = await createContentLoader('*/*.md').load()
  const sections = Object.values(themeConfig.sidebar as Record<string, DefaultTheme.SidebarItem[]>).flat()
  const lines = sections.flatMap(({ text, items = [] }) => [
    `\n## ${text}\n`,
    ...items.map(item => {
      const about = pages.find(page => page.url === item.link)?.frontmatter.description
      if (!about) throw new Error(`llms.txt: ${item.link} has no description`)
      return `- [${item.text}](${site}${item.link}): ${about}`
    }),
  ])
  writeFileSync(join(outDir, 'llms.txt'), `# ${title}\n\n> ${description}\n${lines.join('\n')}\n`)
}
