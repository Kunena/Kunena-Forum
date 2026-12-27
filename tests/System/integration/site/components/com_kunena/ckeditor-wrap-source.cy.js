// The buttons of the tags ([hide], [spoiler]...) of CKEditor put their tags around the selection and keep its lines, formatting, links,
// images, lists and quotes: it became one line of bare text. In the source view the buttons and the scripts (an attachment) write into
// the text which is shown: they wrote into the hidden editor, and the text was lost. An address with brackets, the size of an image which
// was dragged and the kind of a list survive the editor. The editor of the templates is set to CKEditor for the spec (params.ini) and put
// back afterwards; nothing is posted.
describe('Kunena CKEditor: the tag buttons keep the content, and the source view takes what they write', () => {
  const templates = `${Cypress.expose('cmsPath')}/components/com_kunena/template`;
  const originals = {};
  const iniFile = (template) => `${templates}/${template}/config/params.ini`;
  const clearCache = () => cy.task('deleteRelativePath', 'cache/com_kunena_template');
  const editor = () => cy.editor_instance();
  const source = () => cy.get('.ck-source-editing-area textarea').first();
  // Clicks a button of our own: its name is in an attribute, the label is in the language of the site.
  const button = (name) => cy.get(`[data-kunena-button="${name}"]`).first().click();
  // Loads a text, selects from one place to another (paths of the model) and clicks the button.
  const wrap = (text, from, to) => {
    editor().then((kunena) => {
      const { model } = kunena.editor;

      kunena.setData(text);
      model.change((writer) => writer.setSelection(writer.createRange(
        writer.createPositionFromPath(model.document.getRoot(), from),
        writer.createPositionFromPath(model.document.getRoot(), to),
      )));
    });
    button('hidetext');
  };

  before(() => {
    ['agora', 'aurelia'].forEach((template) => {
      cy.readFile(iniFile(template)).then((text) => {
        originals[template] = text;

        const line = 'editorType="ckeditor"';
        const pattern = /^editorType=.*$/m;

        cy.writeFile(iniFile(template), pattern.test(text) ? text.replace(pattern, line) : `${text.trimEnd()}\n${line}\n`);
      });
    });
    clearCache();
  });

  after(() => {
    ['agora', 'aurelia'].forEach((template) => {
      if (originals[template] !== undefined) {
        cy.writeFile(iniFile(template), originals[template]);
        cy.readFile(iniFile(template)).should('eq', originals[template]);
      }
    });
    clearCache();
  });

  beforeEach(() => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit('/index.php?option=com_kunena&view=topic&layout=create&catid=3');
    cy.editor_ready();
  });

  it('puts the tags around lines, formatting, a link and an image', () => {
    const text = 'one [b]two[/b]\n[url=https://example.org]link[/url] [img]https://example.org/a.png[/img] x';

    editor().invoke('setData', text);
    cy.editor_selectAll();
    button('hidetext');
    cy.editor_data().should('eq', `[hide]${text}[/hide]`);
    wrap('one two three', [0, 4], [0, 7]);
    cy.editor_data().should('eq', 'one [hide]two[/hide] three');
  });

  it('puts the cursor between the tags when nothing is selected', () => {
    ['hidetext', 'confidential', 'spoiler', 'ebay'].forEach((name) => {
      const tag = { hidetext: 'hide' }[name] ?? name;

      editor().invoke('setData', '');
      button(name);
      editor().then((kunena) => kunena.editor.execute('input', { text: '123' }));
      cy.editor_data().should('eq', `[${tag}]123[/${tag}]`);
    });
  });

  it('puts the tags on lines of their own around a list, a quote and a part of a list', () => {
    const list = '[list]\n[*]a\n[*]b\n[/list]';
    const quote = '[quote="Jane" post=1]a[/quote]\nb';

    [list, quote].forEach((text) => {
      editor().invoke('setData', text);
      cy.editor_selectAll();
      button('hidetext');
      cy.editor_data().should('eq', `[hide]\n${text}\n[/hide]`);
    });
    wrap('[list]\n[*]a\n[*]b\n[*]c\n[/list]', [1, 0], [2, 1]);
    cy.editor_data().should('eq', '[list]\n[*]a\n[/list]\n[hide]\n[list]\n[*]b\n[*]c\n[/list]\n[/hide]');
    wrap('one\ntwo', [0, 0], [1, 0]);
    cy.editor_data().should('eq', '[hide]one[/hide]\ntwo');
  });

  it('writes into the source view what is shown and sent', () => {
    editor().invoke('setData', 'Hello world');
    cy.editor_source(true);
    source().should('have.value', 'Hello world').then(($area) => $area[0].setSelectionRange(6, 11));
    button('hidetext');
    source().should('have.value', 'Hello [hide]world[/hide]').then(($area) => $area[0].setSelectionRange(5, 5));
    editor().invoke('insertText', ' [attachment=5]a.png[/attachment]');
    source().should('have.value', 'Hello [attachment=5]a.png[/attachment] [hide]world[/hide]');
    cy.editor_posted().should('eq', 'Hello [attachment=5]a.png[/attachment] [hide]world[/hide]');
    editor().then((kunena) => expect(kunena.removeText(/ \[attachment=5]a\.png\[\/attachment]/)).to.eq(1));
    source().should('have.value', 'Hello [hide]world[/hide]');
    cy.editor_source(false);
    cy.editor_data().should('eq', 'Hello [hide]world[/hide]');
  });

  it('sends a message which was not changed as it was written, with the submit of the form', () => {
    const submitted = () => cy.get('#postform').then(($form) => {
      const form = $form[0];

      // All listeners of the submit run, but the form is not sent.
      form.addEventListener('submit', (event) => event.preventDefault(), { once: true });
      form.dispatchEvent(new (form.ownerDocument.defaultView.Event)('submit', { cancelable: true }));

      return form.querySelector('#message').value;
    });

    // The editor writes these two tags the other way round.
    editor().invoke('setData', '[sub][b]a[/b][/sub]');
    submitted().should('eq', '[sub][b]a[/b][/sub]');
    editor().invoke('insertText', 'x');
    submitted().should('eq', 'x[b][sub]a[/sub][/b]');
  });

  it('keeps the kinds of the lists', () => {
    ['1', 'a', 'A', 'i', 'I', 'circle', 'disc', 'square'].forEach((type) => {
      const text = `[list=${type}]\n[*]one\n[*]two\n[/list]`;

      editor().invoke('setData', text);
      cy.editor_data().should('eq', text);
    });
  });

  it('keeps the largest size', () => {
    editor().invoke('setData', '[size=7]large[/size]');
    cy.editor_data().should('eq', '[size=7]large[/size]');
    // The sizes of an old forum, as they are shown.
    editor().invoke('setData', '[size=150]a[/size] [size=20]b[/size]');
    cy.editor_data().should('eq', '[size=4]a[/size] [size=7]b[/size]');
  });

  it('writes the size of a resized image', () => {
    editor().invoke('setData', '[img size=200]https://example.org/a.png[/img]');
    editor().then(({ editor: { model, commands } }) => {
      model.change((writer) => writer.setSelection(model.document.getRoot().getChild(0).getChild(0), 'on'));
      commands.get('resizeImage').execute({ width: '120px' });
    });
    cy.editor_data().should('eq', '[img size=120]https://example.org/a.png[/img]');
  });

  it('writes an address with brackets', () => {
    editor().invoke('setData', 'text');
    cy.editor_selectAll();
    editor().then((kunena) => kunena.editor.execute('link', 'https://example.org/?f[]=1&b=2'));
    cy.editor_data().should('eq', '[url=https://example.org/?f%5B%5D=1&b=2]text[/url]');
  });
});
