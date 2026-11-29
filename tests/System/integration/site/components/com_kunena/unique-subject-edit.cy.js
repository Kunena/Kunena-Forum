// With unique subjects of the topics on, the edit of the first post may not give the topic the subject of another topic either:
// the rule was for a new topic only, and its subject was changed to the one of another topic after.
describe('Kunena unique subjects: the edit of a topic', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const subject = `Cypress unique ${stamp}`;
  const taken = 'Welcome to the forum';
  const old = {};
  const ids = {};

  const token = () => cy.request(`${base}&view=home`).then((page) => /name="([0-9a-f]{32})" value="1"/.exec(page.body)?.[1] ?? 'x');
  const send = (task, body) => token().then((value) => cy.request({
    method: 'POST', url: `${base}&view=topic&task=${task}`, form: true, body: { ...body, [value]: '1' }, failOnStatusCode: false, followRedirect: false,
  }));

  before(() => {
    cy.kunena_setOption('uniqueTopicSubject', '1').then((value) => {
      old.unique = value ?? null;
    });
    cy.kunena_setOption('floodProtection', '0').then((value) => {
      old.flood = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('uniqueTopicSubject', old.unique);
    cy.kunena_setOption('floodProtection', old.flood);
    cy.task('queryDB', `SELECT id FROM #__kunena_topics WHERE first_post_id = ${ids.message || 0}`).then((rows) => {
      rows.forEach(({ id }) => {
        cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${id}`);
      });
    });
    cy.kunena_fixUserCounters();
    cy.kunena_fixCategoryCounters();
  });

  it('keeps the subject when the new one is the subject of another topic', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.then(() => send('post', { catid: 3, subject, message: `A topic ${stamp}.` }));
    cy.task('queryDB', `SELECT id, first_post_id FROM #__kunena_topics WHERE subject = '${subject}'`).then((rows) => {
      expect(rows, 'the topic').to.have.length(1);
      ids.topic = rows[0].id;
      ids.message = rows[0].first_post_id;
    });
    cy.then(() => send('edit', { mesid: ids.message, catid: 3, id: ids.topic, subject: taken, message: `A topic ${stamp}, edited.` }));
    cy.then(() => cy.task('queryDB', `SELECT subject FROM #__kunena_topics WHERE id = ${ids.topic}`)).its('0.subject').should('eq', subject);
  });
});
