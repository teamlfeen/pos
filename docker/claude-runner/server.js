// مشغّل Claude Code لمساعد لفين (TAS-4069)، على نمط وكيل Flow: البرنامج نفسه باشتراك Claude (claude setup-token)،
// بلا أدوات ولا MCP ولا إعدادات ولا جلسات، فيفكر ويرد فقط. لا يُفتح للإنترنت: التطبيق يكلّمه من شبكة الحاويات بمفتاح RUNNER_KEY.
// POST /llm {token, model, system, prompt} ← {text, in, out}، وGET /health.
const http = require('http');
const { spawn } = require('child_process');

const KEY = process.env.RUNNER_KEY || '';
const PORT = +(process.env.PORT || 8787);
const TIMEOUT = +(process.env.RUNNER_TIMEOUT || 90) * 1000;
const MAX = +(process.env.RUNNER_CONCURRENCY || 2);
let busy = 0;

const send = (res, code, body) => { res.writeHead(code, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(body)); };

function run({ token, model, system, prompt }) {
    return new Promise((resolve, reject) => {
        const args = ['-p', '--output-format', 'json', '--tools', '', '--strict-mcp-config', '--setting-sources', '', '--no-session-persistence'];
        if (model) args.push('--model', model);
        if (system) args.push('--system-prompt', system);
        // بيئة نظيفة: التوكن من الطلب وحده، ولا يرث المشغّل أسرار الحاوية
        const env = { PATH: process.env.PATH, HOME: '/tmp/claude-home', CLAUDE_CODE_OAUTH_TOKEN: token, DISABLE_AUTOUPDATER: '1', DISABLE_TELEMETRY: '1' };
        const p = spawn('claude', args, { env, cwd: '/tmp' });
        let out = '', err = '';
        const timer = setTimeout(() => { p.kill('SIGKILL'); reject(new Error('timeout')); }, TIMEOUT);
        p.stdout.on('data', d => { out += d; });
        p.stderr.on('data', d => { err += d; });
        p.on('error', e => { clearTimeout(timer); reject(e); });
        p.on('close', code => {
            clearTimeout(timer);
            let j = null;
            try { j = JSON.parse(out); } catch { /* نص غير JSON */ }
            if (!j || j.is_error || code !== 0) return reject(new Error((j && j.result) || err.trim().slice(0, 300) || out.trim().slice(0, 300) || 'exit ' + code));
            // Claude Code يخزّن التعليمات مؤقتًا، فرموز الإدخال موزعة على ثلاثة حقول
            const u = j.usage || {};
            resolve({ text: String(j.result || ''), in: (u.input_tokens | 0) + (u.cache_creation_input_tokens | 0) + (u.cache_read_input_tokens | 0), out: u.output_tokens | 0 });
        });
        p.stdin.end(prompt);
    });
}

http.createServer((req, res) => {
    if (req.method === 'GET' && req.url === '/health') return send(res, 200, { ok: true, busy });
    if (req.method !== 'POST' || req.url !== '/llm') return send(res, 404, { error: 'not found' });
    if (!KEY || req.headers['x-runner-key'] !== KEY) return send(res, 401, { error: 'unauthorized' });
    if (busy >= MAX) return send(res, 429, { error: 'busy' });
    let body = '';
    req.on('data', d => { body += d; if (body.length > 400000) req.destroy(); });
    req.on('end', async () => {
        let b;
        try { b = JSON.parse(body); } catch { return send(res, 400, { error: 'bad json' }); }
        if (!b.token || !b.prompt) return send(res, 422, { error: 'token and prompt are required' });
        busy++;
        try { send(res, 200, await run(b)); } catch (e) { send(res, 502, { error: String(e.message || e) }); } finally { busy--; }
    });
}).listen(PORT, () => console.log('claude-runner on', PORT));
