import assert from 'node:assert/strict'
import { renderMarkdown } from './markdown.js'

const payloads = {
    'img onerror':   '<img src=x onerror=alert(1)>',
    'script':        '<script>alert(1)</script>',
    'iframe':        '<iframe src="https://evil.example"></iframe>',
    'md javascript': '[x](javascript:alert(1))',
    'a javascript':  '<a href="javascript:alert(1)">x</a>',
    'svg onload':    '<svg onload=alert(1)>',
    'md img js':     '![x](javascript:alert(1))',
    'obfuscated':    '[x](java\tscript:alert(1))',
    'data uri':      '[x](data:text/html;base64,PHNjcmlwdD4=)',
    'autolink js':   '<javascript:alert(1)>',
    'entity js':     '[x](&#x6A;avascript:alert(1))',
    'ref link js':   '[x][r]\n\n[r]: javascript:alert(1)',
    'details open':  '<details open ontoggle=alert(1)>x</details>',
    'protocol rel':  '[x](//evil.example/a)',
}
for (const [name, p] of Object.entries(payloads)) {
    const out = renderMarkdown(p)
    assert.ok(!/<(script|iframe|svg)\b/i.test(out), `${name}: tag viu în ${out}`)
    assert.ok(!/<img[^>]*\sonerror/i.test(out), `${name}: onerror viu în ${out}`)
    assert.ok(!/href\s*=\s*"?\s*(javascript|data):/i.test(out), `${name}: href periculos în ${out}`)
    assert.ok(!/src\s*=\s*"?\s*(javascript|data):/i.test(out), `${name}: src periculos în ${out}`)
    console.log('OK  ', name.padEnd(14), JSON.stringify(out.trim()))
}

const md = '# Titlu\n\n| a | b |\n|---|---|\n| 1 | 2 |\n\n```js\nconst x = 1\n```\n\n[site](https://example.com) și [ancoră](#x) și [rel](/pagina) și [mail](mailto:a@b.ro)\n\n**bold** `cod`'
const out = renderMarkdown(md)
for (const needle of ['<h1', '<table', '<th>a</th>', '<pre><code', '<a href="https://example.com" target="_blank" rel="noopener noreferrer">site</a>', 'href="#x"', 'href="/pagina"', 'href="mailto:a@b.ro"', '<strong>bold</strong>', '<code>cod</code>']) {
    assert.ok(out.includes(needle), `markdown normal: lipsește ${needle}\n${out}`)
}
const external = renderMarkdown('![sigla](https://evil.example/p.png?q=secret) și ![rel](//evil.example/x.png)')
assert.ok(!/<img/i.test(external), `imagine externă încărcată: ${external}`)
assert.ok(external.includes('sigla') && external.includes('https://evil.example/p.png'), `textul alternativ + adresa lipsesc: ${external}`)
assert.ok(!/<a[^>]*evil\.example\/a/.test(renderMarkdown('[x](//evil.example/a)')), 'link //extern rămas activ')
assert.ok(renderMarkdown('![logo](/media/logo.png)').includes('<img src="/media/logo.png"'), 'imaginea relativă a dispărut')
console.log('OK   imagini externe doar ca text, relative intacte')

console.log('OK   markdown normal intact (titlu, tabel, cod, linkuri https/relativ/ancoră/mailto)')
