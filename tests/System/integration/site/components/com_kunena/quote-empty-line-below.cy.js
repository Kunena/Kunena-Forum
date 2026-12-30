// The Quote button gives the reply form the [quote] block of the message. The block was the whole text: on a phone, without the arrow
// keys of a keyboard, the cursor could not leave the quote, and the reply was written into it. An empty line below the quote takes
// the reply, as Multi-quote has it. Both editors; the settings of the templates are put back and nothing is posted.
describe('Kunena reply form: an empty line below the quote', () => {
  const templates = `${Cypress.expose('cmsPath')}/components/com_kunena/template`;
  const iniFile = (template) => `${templates}/${template}/config/params.ini`;
  const originals = {};
  const stamp = Date.now();
  const user = { name: 'ci-user', password: 'ci-user-17082005-x' };
  const ids = {};
  const useEditor = (editor) => {
    Object.keys(originals).forEach((template) => {
      const line = `editorType="${editor}"`;
      const pattern = /^editorType=.*$/m;
      const text = originals[template];

      cy.writeFile(iniFile(template), pattern.test(text) ? text.replace(pattern, line) : `${text.trimEnd()}\n${line}\n`);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  };
  const quote = () => cy.visit(`/index.php?option=com_kunena&view=topic&layout=reply&catid=3&id=${ids.topic}&mesid=${ids.first}&quote=1`);

  before(() => {
    ['agora', 'aurelia'].forEach((template) => {
      cy.readFile(iniFile(template)).then((text) => {
        originals[template] = text;
      });
    });
  });

  after(() => {
    Object.keys(originals).forEach((template) => {
      cy.writeFile(iniFile(template), originals[template]);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  beforeEach(() => {
    cy.viewport(375, 812);
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress quote line ${stamp}', 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, UNIX_TIMESTAMP(), 0, 'x', 'Visitor', 0, UNIX_TIMESTAMP(), 0, 'x', 'Visitor', 0, '')`,
    ).then((topic) => {
      ids.topic = topic.insertId;

      return cy.task(
        'queryDB',
        `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (0, ${topic.insertId}, 3, 'Visitor', 0, '', 'Cypress quote line ${stamp}', UNIX_TIMESTAMP() - 3600, '', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
      );
    }).then((message) => {
      ids.first = message.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'Quoted text ${stamp}')`);
      cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${message.insertId}, last_post_id = ${message.insertId} WHERE id = ${ids.topic}`);
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_user_read WHERE topic_id = ${ids.topic}`);
  });

  it('is there in CKEditor', () => {
    useEditor('ckeditor');
    cy.doFrontendLogin(user.name, user.password, false);
    quote();
    cy.editor_ready();
    cy.editor_instance().then((kunena) => {
      const blocks = [...kunena.editor.model.document.getRoot().getChildren()];

      expect(blocks[0].name, 'the quote comes first').to.equal('blockQuote');
      expect(blocks.at(-1).name, 'the last block').to.equal('paragraph');
      expect(blocks.at(-1).isEmpty, 'the last block is empty').to.equal(true);
    });
  });

  it('is there in SCEditor', () => {
    useEditor('sceditor');
    cy.doFrontendLogin(user.name, user.password, false);
    quote();
    cy.window().should((win) => {
      expect(Boolean(win.sceditor?.instance(win.document.getElementById('message'))), 'the SCEditor').to.equal(true);
    });
    cy.window().then((win) => {
      const editor = win.sceditor.instance(win.document.getElementById('message'));

      editor.sourceMode(false);

      const last = [...editor.getBody().children].filter((element) => !element.matches('.sceditor-nlf, .sceditor-selection')).at(-1);

      expect(editor.getBody().querySelector('blockquote').textContent, 'the quote').to.include(`Quoted text ${stamp}`);
      expect(last.matches('blockquote'), 'the last block is the quote').to.equal(false);
      expect(last.textContent.trim(), 'the last block is empty').to.equal('');
    });
  });
});
