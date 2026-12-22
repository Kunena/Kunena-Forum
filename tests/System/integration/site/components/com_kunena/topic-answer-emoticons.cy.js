// The plain text of a post left the codes of the emoticons and the address of a [map] in: the box of the accepted answer showed
// "Nog een keer met spatie :rolleyes: :neutral: Eindhoven, Arcachonhof 8", and the description of the page had ":rolleyes:" in it.
describe('Kunena topic page: the emoticons and the map in the excerpts', () => {
  const base = '/index.php?option=com_kunena';
  const subject = `Cypress answer emoticons ${Date.now()}`;
  const first = 'CK Editor en emoticons wat gaat er fout? :rolleyes: kweenie. Werkt gewoon.';
  const answer = 'Nog een keer met spatie :rolleyes: :neutral: [video]https://x.test/v[/video] [map]Eindhoven, Arcachonhof 8[/map]';
  const ids = {};
  let acceptedAnswers;

  const addMessage = (parent, text) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (${parent}, ${ids.topic}, 3, 'ci-admin', 797, '', '${subject}', UNIX_TIMESTAMP(), '127.0.0.1', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
  ).then((message) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, '${text}')`)
    .then(() => cy.wrap(message.insertId)));

  before(() => {
    cy.kunena_setOption('acceptedAnswers', '1').then((value) => {
      acceptedAnswers = value;
    });
  });

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, '${subject}', 0, 0, 0, 0, 0, 2, 0, 0, 0, 0, 0, UNIX_TIMESTAMP(), 797, '${first}', '', 0, UNIX_TIMESTAMP(), 797, '${answer}', '', 0, '')`,
    ).then((topic) => {
      ids.topic = topic.insertId;
      addMessage(0, first).then((firstId) => {
        addMessage(firstId, answer).then((answerId) => {
          cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${firstId}, last_post_id = ${answerId}, answer_id = ${answerId} WHERE id = ${ids.topic}`);
        });
      });
    });
  });

  after(() => {
    cy.kunena_setOption('acceptedAnswers', acceptedAnswers === undefined ? null : acceptedAnswers);
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid IN (SELECT id FROM #__kunena_messages WHERE thread = ${ids.topic})`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
  });

  it('shows a guest the words of the posts only', () => {
    cy.visit(`${base}&view=topic&catid=3&id=${ids.topic}`);
    cy.get('meta[name="description"]').should('have.attr', 'content', 'CK Editor en emoticons wat gaat er fout? kweenie. Werkt gewoon.');
    cy.get('.kunena-topic-answer-text').should('have.text', 'Nog een keer met spatie');
  });
});
