const test = require('node:test');
const assert = require('node:assert/strict');
const { createMessageDispatcher, resolveVerifiedSender, phoneFromJid, tokenMatches, selectChatbotEndpoint } = require('../gateway');
const message = (id, jid = '628123456789@s.whatsapp.net') => ({ key: { id, remoteJid: jid }, message: { conversation: id } });

test('local chatbot worker is preferred only when healthy, with safe startup fallback', async () => {
  const primary = 'http://127.0.0.1:8000/api/chatbot/reply';
  const worker = 'http://127.0.0.1:8002/api/chatbot/reply';
  assert.equal(await selectChatbotEndpoint(primary, worker, async url => {
    assert.equal(url, 'http://127.0.0.1:8002/up');
  }), worker);
  assert.equal(await selectChatbotEndpoint(primary, worker, async () => { throw new Error('connection refused'); }), primary);
  assert.equal(await selectChatbotEndpoint(primary, undefined, () => assert.fail('no worker to probe')), primary);
});

test('a slow bot response never holds up recording the next incoming message', async () => {
  const recorded = [];
  const replied = [];
  let releaseFirst;
  const first = new Promise(resolve => { releaseFirst = resolve; });
  let secondRecorded;
  const ready = new Promise(resolve => { secondRecorded = resolve; });
  const dispatch = createMessageDispatcher(async (msg, data) => {
    replied.push(data);
    if (msg.key.id === 'a') await first;
  }, { prepare: async msg => {
    recorded.push(msg.key.id);
    if (msg.key.id === 'b') secondRecorded();
    return msg.key.id;
  } });
  const pending = dispatch({ type: 'notify', messages: [message('a'), message('b'), message('b')] });
  await ready;
  assert.deepEqual(recorded, ['a', 'b']);
  assert.deepEqual(replied, ['a']);
  releaseFirst();
  await pending;
  assert.deepEqual(replied, ['a', 'b']);
});

test('all messages processed once, in order within a conversation', async () => {
  const result = [];
  const dispatch = createMessageDispatcher(async (msg) => {
    await new Promise((resolve) => setTimeout(resolve, msg.key.id === 'a' ? 20 : 0));
    result.push(msg.key.id);
  });
  await Promise.all([dispatch({ type: 'notify', messages: [message('a'), message('b')] }), dispatch({ type: 'notify', messages: [message('a'), message('c')] })]);
  assert.deepEqual(result, ['a', 'b', 'c']);
});
test('ignore group, status, outgoing and old history while importing recent missed messages', async () => {
  const processed = [];
  const prepared = [];
  const dispatch = createMessageDispatcher(async (msg) => processed.push(msg.key.id),
    { prepare: async (msg, type) => { prepared.push([msg.key.id, type]); } });
  await dispatch({ type: 'notify', messages: [message('group', '123@g.us'), message('status', 'status@broadcast'), { ...message('own'), key: { ...message('own').key, fromMe: true } }] });
  const recent = { ...message('missed'), messageTimestamp: Math.floor(Date.now() / 1000) - 30 };
  await dispatch({ type: 'append', messages: [message('history'), recent, recent,
    { ...message('old'), messageTimestamp: Math.floor(Date.now() / 1000) - 25 * 3600 }] });
  assert.deepEqual(processed, ['missed']);
  assert.deepEqual(prepared, [['missed', 'append']]);
});
test('LID requires a trusted phone mapping', async () => {
  assert.equal(phoneFromJid('998877665544@lid'), null);
  assert.equal(await resolveVerifiedSender({}, { remoteJid: '998877665544@lid' }), null);
  assert.equal(await resolveVerifiedSender({}, { remoteJid: '998877665544@lid', remoteJidAlt: '628123456789@s.whatsapp.net' }), '628123456789@s.whatsapp.net');
  assert.equal(await resolveVerifiedSender({ signalRepository: { lidMapping: { getPNForLID: async () => '628999999999@s.whatsapp.net' } } }, { remoteJid: '998877665544@lid' }), '628999999999@s.whatsapp.net');
  assert.equal(await resolveVerifiedSender({}, { remoteJid: '998877665544@hosted.lid', remoteJidAlt: '628123456789@hosted' }), '628123456789@s.whatsapp.net');
  assert.equal(await resolveVerifiedSender({}, { remoteJid: '998877665544@lid', remoteJidAlt: '998877665544@lid' }), null);
});
test('missing or mismatched secrets never authorize outbound messages', () => {
  assert.equal(tokenMatches('', ''), false);
  assert.equal(tokenMatches('abc', 'abcd'), false);
  assert.equal(tokenMatches('secret', 'secret'), true);
});
test('failed delivery can be retried without breaking the chat queue', async () => {
  let attempts = 0;
  const dispatch = createMessageDispatcher(async () => { if (++attempts === 1) throw new Error('offline'); });
  const event = { type: 'notify', messages: [message('retry')] };
  assert.equal((await dispatch(event))[0].status, 'rejected');
  assert.equal((await dispatch(event))[0].status, 'fulfilled');
  assert.equal(attempts, 2);
});
