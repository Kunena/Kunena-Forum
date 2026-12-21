// A text of one character, 0, is a text: PHP takes it for an empty one. A poll lost its option "0" (how many children: 0, 1, 2), a
// post with the answer 0 was refused, and an edit which left only a 0 deleted the post, as one which empties the text does.
describe('Kunena: the text 0', () => {
  const base = '/index.php?option=com_kunena';
  const subject = `Cypress zero ${Date.now()}`;
  const user = { name: 'ci-user', password: 'ci-user-17082005-x' };
  const options = { pollEnabled: '1', floodProtection: '0', userEdit: '1', userDeleteMessage: '2' };
  const old = {};
  const ids = {};

  const send = (page, task, body) => cy.request(page).then((response) => {
    const token = /name="([0-9a-f]{32})" value="1"/.exec(response.body)[1];

    return cy.request({
      method: 'POST',
      url: `${base}&view=topic&task=${task}`,
      form: true,
      body: { ...body, [token]: '1' },
      failOnStatusCode: false,
      followRedirect: false,
    }).its('status').should('be.lessThan', 500);
  });

  before(() => {
    Object.entries(options).forEach(([name, value]) => {
      cy.kunena_setOption(name, value).then((before) => {
        old[name] = before ?? null;
      });
    });
    cy.task('queryDB', 'SELECT allowPolls FROM #__kunena_categories WHERE id = 3').then((rows) => {
      old.allowPolls = rows[0].allowPolls;
    });
    cy.task('queryDB', 'UPDATE #__kunena_categories SET allowPolls = 1 WHERE id = 3');
  });

  after(() => {
    cy.then(() => {
      Object.keys(options).forEach((name) => cy.kunena_setOption(name, old[name]));
      cy.task('queryDB', `UPDATE #__kunena_categories SET allowPolls = ${Number(old.allowPolls)} WHERE id = 3`);
    });
    cy.task('queryDB', `SELECT id, poll_id FROM #__kunena_topics WHERE subject = '${subject}'`).then((rows) => {
      rows.forEach(({ id, poll_id: poll }) => {
        cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${id}`);
        cy.task('queryDB', `DELETE h FROM #__kunena_messages_history AS h INNER JOIN #__kunena_messages AS m ON m.id = h.message_id WHERE m.thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_read WHERE topic_id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_polls_options WHERE pollid = ${poll}`);
        cy.task('queryDB', `DELETE FROM #__kunena_polls WHERE id = ${poll}`);
      });
    });
    cy.kunena_fixUserCounters();
    cy.task('queryDB', "UPDATE #__kunena_categories c SET numTopics = (SELECT COUNT(*) FROM #__kunena_topics t WHERE t.category_id = c.id AND t.hold = 0 AND t.moved_id = 0), numPosts = (SELECT COALESCE(SUM(t.posts), 0) FROM #__kunena_topics t WHERE t.category_id = c.id AND t.hold = 0 AND t.moved_id = 0) WHERE c.id = 3");
  });

  it('keeps the option 0 of a poll, and a post which is edited to 0', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    send(`${base}&view=topic&layout=create&catid=3`, 'post', {
      catid: 3, subject, message: 'How many children?', poll_title: 'Children', 'polloptionsID[new1]': '0', 'polloptionsID[new2]': '1 or more',
    });
    cy.task('queryDB', `SELECT t.id, t.first_post_id, GROUP_CONCAT(o.text ORDER BY o.id SEPARATOR '|') AS options FROM #__kunena_topics AS t LEFT JOIN #__kunena_polls_options AS o ON o.pollid = t.poll_id WHERE t.subject = '${subject}' GROUP BY t.id`).then((rows) => {
      expect(rows, 'the topic').to.have.length(1);
      expect(rows[0].options, 'the options of the poll').to.eq('0|1 or more');
      ids.topic = rows[0].id;
      ids.message = rows[0].first_post_id;
    });
    cy.then(() => send(`${base}&view=topic&catid=3&id=${ids.topic}`, 'edit', { catid: 3, id: ids.topic, mesid: ids.message, subject, message: '0' }));
    cy.then(() => cy.task('queryDB', `SELECT m.hold, x.message FROM #__kunena_messages AS m INNER JOIN #__kunena_messages_text AS x ON x.mesid = m.id WHERE m.id = ${ids.message}`)).then((rows) => {
      expect(rows[0].hold, 'the post is not deleted').to.eq(0);
      expect(rows[0].message, 'the text of the post').to.eq('0');
    });
    cy.then(() => cy.visit(`${base}&view=topic&catid=3&id=${ids.topic}`));
    cy.get('.kmsg').first().invoke('text').then((text) => expect(text.trim(), 'the text on the page').to.match(/^0/));
  });
});
