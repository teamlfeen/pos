# مشغّل Claude Code لمساعد لفين (TAS-4069): حاوية داخلية بلا منافذ عامة، والتطبيق يكلّمها على http://claude:8787
FROM node:22-slim
RUN npm install -g @anthropic-ai/claude-code && npm cache clean --force && mkdir -p /tmp/claude-home && chown node:node /tmp/claude-home
WORKDIR /srv
COPY server.js .
USER node
ENV PORT=8787
CMD ["node", "server.js"]
