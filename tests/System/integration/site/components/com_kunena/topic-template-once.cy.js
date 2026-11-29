// The template of a category is put in an empty form of a new topic only: the text of a refused post has it already, and it was
// added again before it on each retry.
describe('Kunena forms: the template of the category in a refused new topic', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const template = `Cypress template ${stamp}`;
  const old = {};
  const ids = {};

  const field = (url) => cy.request(url).its('body').then((body) => {
    const match = /<textarea[^>]*name="message"[^>]*>([\s\S]*?)<\/textarea>/.exec(String(body));

    expect(match, 'the field of the message').not.to.eq(null);

    return match[1];
  });

  before(() => {
    cy.task('queryDB', 'SELECT topictemplate FROM #__kunena_categories WHERE id = 3').then((rows) => {
      old.template = rows[0].topictemplate;
    });
    cy.task('queryDB', `UPDATE #__kunena_categories SET topictemplate = '${template}' WHERE id = 3`);
    cy.kunena_setOption('floodProtection', '600').then((value) => {
      old.flood = value ?? null;
    });
    cy.kunena_setOption('pickupCategory', '0').then((value) => {
      old.pickup = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('floodProtection', old.flood);
    cy.kunena_setOption('pickupCategory', old.pickup);
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_categories SET topictemplate = ${old.template === null ? 'NULL' : `'${String(old.template).replaceAll("'", "\'")}'`} WHERE id = 3`));
    cy.task('deleteRelativePath', 'cache/kunena');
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
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${ids.recent}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${ids.recent}`);
  });

  it('keeps one template in the text which comes back', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    field(`${base}&view=topic&layout=create&catid=3`).should('contain', template);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({ method: 'POST', url: `${base}&view=topic&task=post`, form: true, body: { catid: 3, subject: `Cypress template ${stamp}`, message: `${template} and my text`, [token]: '1' }, failOnStatusCode: false, followRedirect: false });
    });
    field(`${base}&view=topic&layout=create&catid=3`).then((text) => {
      expect(text.split(template).length - 1, 'the templates in the field').to.eq(1);
    });
  });
});
