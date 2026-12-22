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
});
