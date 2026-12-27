// A search of words with the signs of an address ("&", "+", "#"): the form sent the visitor to an address in which they were not encoded, so
// "R&D" searched "R", "C++" searched "C", and the links to the next pages did the same.
describe('Kunena search: words with the signs of an address', () => {
  const base = '/index.php?option=com_kunena';
  const ids = {};

  beforeEach(() => {
    cy.task(
      'queryDB',
      "INSERT INTO #__kunena_topics (category_id, subject, posts, hold, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, params) VALUES (3, 'Cypress signs', 2, 0, 0, UNIX_TIMESTAMP(), 797, 'x', 'ci-admin', 0, UNIX_TIMESTAMP(), 797, 'x', 'ci-admin', '')",
    ).then((topic) => {
      ids.topic = topic.insertId;
    });
    cy.then(() => [1, 2].forEach(() => {
      cy.task(
        'queryDB',
        `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, hold, modified_reason) VALUES (0, ${ids.topic}, 3, 'ci-admin', 797, '', 'Cypress signs', UNIX_TIMESTAMP(), '', 0, '')`,
      ).then((message) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'Our Rzq&Dzq uses Czq++ here')`));
    }));
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = (SELECT MIN(id) FROM #__kunena_messages WHERE thread = ${ids.topic}), last_post_id = (SELECT MAX(id) FROM #__kunena_messages WHERE thread = ${ids.topic}) WHERE id = ${ids.topic}`));
  });

  ['Rzq&Dzq', 'Czq++'].forEach((words) => {
    it(`searches ${words}, and page 2 too`, () => {
      cy.visit(`${base}&view=search`);
      cy.get('input[name="query"]').filter(':visible').first().clear().type(words);
      cy.get('input[name="query"]').filter(':visible').first().closest('form').then(($form) => $form[0].submit());
      cy.location('search').should('contain', `query=${encodeURIComponent(words)}`);
      cy.get('body').should('contain', 'Cypress signs');

      // One result on a page: the link to the second one keeps the words.
      cy.location('href').then((href) => cy.visit(`${href}&limit=1`));
      cy.get('.pagination a[href*="start="]').first().invoke('attr', 'href').should('contain', `query=${encodeURIComponent(words)}`);
    });
  });
});
