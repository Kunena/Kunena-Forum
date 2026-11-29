// The quick reply under the posts (template option quick = 2) replies to the last post of the topic: it checked the right of the
// message of the page (the one of the address, or the first of the page), so a moderator who opened a message which waits for
// approval had no quick reply, although the topic takes replies.
describe('Kunena quick reply under the posts: the message which it replies to', () => {
  const stamp = Date.now();
  const params = () => `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const old = {};
  const ids = {};

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value ?? null;
    });
    cy.kunena_setOption('quickReply', '1').then((value) => {
      old.quickReply = value ?? null;
    });
    cy.readFile(params()).then((text) => {
      old.params = text;

      return cy.writeFile(params(), /^quick=.*$/m.test(text) ? text.replace(/^quick=.*$/m, 'quick="2"') : `${text.trimEnd()}\nquick="2"\n`);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  after(() => {
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('quickReply', old.quickReply);
    cy.kunena_setOption('template', old.template);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  beforeEach(() => {
    // A reply of topic 9 which waits for approval (older than the last post).
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (10, 9, 3, 'ci-user', 798, '', 'Re: held ${stamp}', UNIX_TIMESTAMP() - 86400 * 400, '127.0.0.2', 0, 0, 1, 0, 0, 0, 0, 0, '')`,
    ).then((message) => {
      ids.held = message.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'A reply which waits ${stamp}.')`);
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${ids.held}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${ids.held}`);
  });

  it('shows the quick reply on the page of a message which waits', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.then(() => cy.request(`/index.php?option=com_kunena&view=topic&catid=3&id=9&mesid=${ids.held}`)).its('body').then((body) => {
      expect(body, 'the message which waits').to.contain(`A reply which waits ${stamp}`);
      expect(body, 'the quick reply under the posts').to.match(/id="postform"[^>]*>/);
    });
  });
});
