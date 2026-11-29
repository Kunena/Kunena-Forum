// The fields of a refused reply (here: by the flood protection) come back in the reply form of their topic only: they filled the
// next reply form of any topic (and the form of a new topic) with their text, their subject and their private part.
describe('Kunena forms: the fields of a refused reply', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const text = `The refused reply ${stamp}`;
  const old = {};
  const ids = {};

  // The text of the field of the message of a form (the debug bar of the site shows the session too: not the whole page).
  const field = (url) => cy.request(url).its('body').then((body) => {
    const match = /<textarea[^>]*name="message"[^>]*>([\s\S]*?)<\/textarea>/.exec(String(body));

    expect(match, `the field of the message of ${url}`).not.to.eq(null);

    return match[1];
  });

  before(() => {
    cy.kunena_setOption('floodProtection', '600').then((value) => {
      old.flood = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('floodProtection', old.flood);
  });

  beforeEach(() => {
    // A post of ci-user of now: his next post is refused by the flood protection.
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (10, 9, 3, 'ci-user', 798, '', 'Re: flood ${stamp}', UNIX_TIMESTAMP(), '127.0.0.1', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
    ).then((message) => {
      ids.recent = message.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'A recent post.')`);
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${ids.recent}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${ids.recent}`);
    cy.task('queryDB', `SELECT mesid FROM #__kunena_messages_text WHERE message LIKE '%${text}%'`).then((rows) => {
      expect(rows, 'no post was saved').to.have.length(0);
    });
  });

  it('fills only the reply form of their topic', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({ method: 'POST', url: `${base}&view=topic&task=post`, form: true, body: { catid: 3, id: 9, parentid: 10, subject: 'Re: Which template do you use?', message: text, [token]: '1' }, failOnStatusCode: false, followRedirect: false });
    });

    // The reply form of another topic, and the form of a new topic.
    field(`${base}&view=topic&layout=reply&catid=3&id=1`).should('not.contain', text);
    field(`${base}&view=topic&layout=create&catid=3`).should('not.contain', text);
    // The reply form of its topic keeps it (the other forms leave it).
    field(`${base}&view=topic&layout=reply&catid=3&id=9`).should('contain', text);
  });
});
