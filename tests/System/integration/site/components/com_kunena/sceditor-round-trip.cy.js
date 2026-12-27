// A message comes back from the SCEditor with the post and the user of its quotes, the language of its code and the kinds of its lists:
// two edits took the link to the quoted message away, [code type=php] became [code] and [list=1] a list of bullets. The template and
// the editor of the site are put back; nothing is posted.
describe('Kunena SCEditor: quotes, code and lists keep their parameters', () => {
  const params = `${Cypress.expose('cmsPath')}/components/com_kunena/template/aurelia/config/params.ini`;
  let original;
  let oldTemplate;
  let templateSaved = false;

  // The text after one and after a second edit, without the empty lines at its end.
  const edited = (text) => cy.window().then((win) => {
    const editor = win.sceditor.instance(win.document.getElementById('message'));
    const edit = (value) => {
      editor.val(value);

      return editor.val().trim();
    };
    const first = edit(text);

    expect(edit(first), 'the second edit').to.equal(first);

    return first;
  });

  before(() => {
    cy.kunena_getOption('template').then((option) => {
      oldTemplate = option;
      templateSaved = true;
    });
    cy.kunena_setOption('template', 'aurelia');
    cy.readFile(params).then((content) => {
      original = content;

      const line = 'editorType="sceditor"';

      cy.writeFile(params, /^editorType=.*$/m.test(content) ? content.replace(/^editorType=.*$/m, line) : `${content.trimEnd()}\n${line}\n`);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  after(() => {
    cy.then(() => {
      if (original !== undefined) {
        cy.writeFile(params, original);
      }
    });
    cy.then(() => {
      if (templateSaved) {
        cy.kunena_setOption('template', oldTemplate === undefined ? null : oldTemplate);
      }
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  beforeEach(() => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit('/index.php?option=com_kunena&view=topic&layout=create&catid=3');
    cy.window().should((win) => {
      expect(Boolean(win.sceditor?.instance(win.document.getElementById('message'))), 'the SCEditor').to.equal(true);
    });
    cy.window().then((win) => win.sceditor.instance(win.document.getElementById('message')).sourceMode(false));
  });

  it('keeps the post and the user of a quote', () => {
    edited('[quote="Jane post=12 userid=5"]a[/quote]').should('equal', '[quote="Jane post=12 userid=5"]a[/quote]');
    // As the editor wrote it before.
    edited('[quote=Jan de Boer post=12 userid=5]a[/quote]').should('equal', '[quote="Jan de Boer post=12 userid=5"]a[/quote]');
    edited('[quote=Jane]a[/quote]').should('equal', '[quote=Jane]a[/quote]');
    edited('[quote]a[/quote]').should('equal', '[quote]a[/quote]');
  });

  it('keeps the language of a code', () => {
    edited('[code type=php]$a;[/code]').should('equal', '[code type=php]$a;[/code]');
    edited('[code=php]$a;[/code]').should('equal', '[code type=php]$a;[/code]');
    edited('[code]$a;[/code]').should('equal', '[code]$a;[/code]');
  });

  it('keeps the kind of a list', () => {
    edited('[list=1]\n[*]a\n[/list]').should('equal', '[ol]\n[li]a[/li]\n[/ol]');
    ['A', 'a', 'i', 'circle'].forEach((type) => {
      edited(`[list=${type}]\n[*]a\n[/list]`).should('equal', `[list=${type}]\n[li]a[/li]\n[/list]`);
    });
    edited('[list]\n[*]a\n[/list]').should('equal', '[ul]\n[li]a[/li]\n[/ul]');
  });

  it('keeps the indent of code and of a Markdown list', () => {
    ['[code]if x:\n    y = 1\n   z[/code]', '- a\n    - b\n   - c'].forEach((text) => {
      edited(text).should('equal', text);
    });
  });

  it('adds no empty lines above a table over several lines', () => {
    edited('text\n\n[table]\n[tr]\n[td]a[/td]\n[td]b[/td]\n[/tr]\n[tr]\n[td]c[/td]\n[td]d[/td]\n[/tr]\n[/table]\nafter').should('match', /^text\n\n\[table]/);
  });
});
