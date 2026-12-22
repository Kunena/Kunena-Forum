// The private part of a post follows the rules of the text: the maximum of links, and no links of a new user. Only the message itself was
// checked, so any number of links reached the author of the post replied to.
describe('Kunena private part: the rules of the links', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const old = {};
  const links = (count) => Array.from({ length: count }, (_, i) => `https://spam${i}.example/a`).join(' and ');
  const subjects = ['many', 'one', 'new', 'only'].map((name) => `Cypress private links ${name} ${stamp}`);

  const send = (task, body) => cy.request(`${base}&view=home`).then((page) => cy.request({
    method: 'POST',
    url: `${base}&view=topic&task=${task}`,
    form: true,
    body: { catid: 3, ...body, [/name="([0-9a-f]{32})" value="1"/.exec(page.body)[1]]: '1' },
    failOnStatusCode: false,
    followRedirect: false,
  }));
  const saved = (subject) => cy.task('queryDB', `SELECT m.id, p.body FROM #__kunena_messages m LEFT JOIN #__kunena_private_post_map pm ON pm.message_id = m.id LEFT JOIN #__kunena_private p ON p.id = pm.private_id WHERE m.subject = '${subject}'`);

  before(() => {
    Object.entries({ privateMessage: '1', floodProtection: '0', maxLinks: '2', newUsersPreventPostUrlImages: '0', minimalUserPostsAddUrlImage: '10' }).forEach(([name, value]) => cy.kunena_setOption(name, value).then((previous) => {
      old[name] = previous ?? null;
    }));
  });

  beforeEach(() => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
  });

  after(() => {
    cy.then(() => Object.entries(old).forEach(([name, value]) => cy.kunena_setOption(name, value)));
    cy.task('queryDB', `SELECT id, thread FROM #__kunena_messages WHERE subject IN ('${subjects.join("', '")}')`).then((rows) => rows.forEach((row) => {
      cy.task('queryDB', `DELETE p, u FROM #__kunena_private_post_map pm JOIN #__kunena_private p ON p.id = pm.private_id LEFT JOIN #__kunena_private_user_map u ON u.private_id = p.id WHERE pm.message_id = ${row.id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_private_post_map WHERE message_id = ${row.id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${row.id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${row.id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${row.thread}`);
      cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${row.thread}`);
    }));
    cy.kunena_fixUserCounters();
    cy.kunena_fixCategoryCounters();
  });

  it('counts the links of the private part, in a new post and in an edit', () => {
    send('post', { subject: subjects[0], message: 'The public text.', message_private: links(3) });
    saved(subjects[0]).its('length').should('eq', 0);

    // Together with the ones of the message.
    send('post', { subject: subjects[0], message: links(2), message_private: links(1) });
    saved(subjects[0]).its('length').should('eq', 0);

    send('post', { subject: subjects[1], message: links(1), message_private: links(1) });
    saved(subjects[1]).then((rows) => {
      expect(rows, 'the post with two links').to.have.length(1);
      expect(rows[0].body).to.eq(links(1));

      send('edit', { mesid: rows[0].id, subject: subjects[1], message: 'The public text.', message_private: links(3) });
      saved(subjects[1]).its(0).its('body').should('eq', links(1));

      send('edit', { mesid: rows[0].id, subject: subjects[1], message: 'The public text.', message_private: 'Changed.' });
      saved(subjects[1]).its(0).its('body').should('eq', 'Changed.');
    });
  });

  it('takes the links out of the private part of a new user', () => {
    cy.kunena_setOption('newUsersPreventPostUrlImages', '1');
    cy.kunena_setOption('minimalUserPostsAddUrlImage', '999999');

    send('post', { subject: subjects[2], message: 'The text of a new user.', message_private: 'Look: [url]https://spam.example/a[/url] here' });
    saved(subjects[2]).then((rows) => {
      expect(rows, 'the post').to.have.length(1);
      expect(rows[0].body).to.match(/^Look:\s+here$/);
    });

    // A post with a private text only has no links which are taken out: it was refused as one.
    send('post', { subject: subjects[3], message: '', message_private: 'Only for you.' });
    saved(subjects[3]).then((rows) => {
      expect(rows, 'the post without a public text').to.have.length(1);
      expect(rows[0].body).to.eq('Only for you.');
    });
  });
});
