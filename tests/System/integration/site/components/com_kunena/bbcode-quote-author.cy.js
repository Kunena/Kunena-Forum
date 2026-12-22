// The name of a quote with the link to its message is the name of the author of that message: a quote typed by hand
// ([quote="x post=N userid=M"]) put the name of any member on any text, with the link to a real message.
describe('Kunena BBCode: the author of a quote', () => {
  const stamp = Date.now();
  const ids = {};

  const message = (userid, name, text) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (10, 9, 3, '${name}', ${userid}, '', 'Re: quote author ${stamp}', UNIX_TIMESTAMP(), '127.0.0.1', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
  ).then((result) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${result.insertId}, '${text}')`).then(() => result.insertId));

  beforeEach(() => {
    // A post of a guest, and a quote of it which names ci-admin.
    message(0, `Guest ${stamp}`, 'The real text.').then((quoted) => {
      ids.quoted = quoted;
      message(798, 'ci-user', `[quote="x post=${quoted} userid=797"]A text which ci-admin did not write ${stamp}[/quote]`).then((quoting) => {
        ids.quoting = quoting;
      });
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid IN (${ids.quoted}, ${ids.quoting})`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id IN (${ids.quoted}, ${ids.quoting})`);
  });

  it('names the author of the quoted message', () => {
    cy.then(() => cy.request(`/index.php?option=com_kunena&view=topic&catid=3&id=9&mesid=${ids.quoting}`)).then((page) => {
      const body = String(page.body);
      const quote = body.slice(body.lastIndexOf('<blockquote', body.indexOf(`A text which ci-admin did not write ${stamp}`)), body.indexOf(`A text which ci-admin did not write ${stamp}`));

      expect(quote, 'the head of the quote').to.include(`Guest ${stamp}`);
      expect(quote, 'the name of the tag').not.to.include('ci-admin');
    });
  });

  // SCEditor writes the tag without the quotation marks: the post and the user were not read, and the quote had no link to its message.
  it('links to the quoted message when the tag has no quotation marks', () => {
    cy.then(() => message(798, 'ci-user', `[quote=x post=${ids.quoted} userid=797]Written in SCEditor ${stamp}[/quote]`)).then((quoting) => {
      cy.request(`/index.php?option=com_kunena&view=topic&catid=3&id=9&mesid=${quoting}`).then((page) => {
        const body = String(page.body);
        const quote = body.slice(body.lastIndexOf('<blockquote', body.indexOf(`Written in SCEditor ${stamp}`)), body.indexOf(`Written in SCEditor ${stamp}`));

        cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${quoting}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${quoting}`);
        expect(quote, 'the head of the quote').to.include(`Guest ${stamp}`);
        expect(quote, 'the link').to.match(new RegExp(`<a href="[^"]*#${ids.quoted}"`));
      });
    });
  });
});
