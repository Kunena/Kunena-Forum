// The toolbar of CKEditor on a phone (issue #10605): its five rows left no room for the text above the keyboard of the screen. Below
// 768px it is one row, and the buttons which do not fit are in its "more" menu. On a wider screen all the buttons are shown, those of
// Kunena on a row of their own. The width is read when the editor is created: the viewport is set before the visit. Nothing is posted.
describe('Kunena CKEditor: the toolbar on a phone', () => {
  const base = '/index.php?option=com_kunena';
  const params = `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const old = {};

  // A line of the ini file of the template Agora.
  const set = (text, name, value) => {
    const line = `${name}="${value}"`;
    const pattern = new RegExp(`^${name}=.*$`, 'm');

    return pattern.test(text) ? text.replace(pattern, line) : `${text.trimEnd()}\n${line}\n`;
  };

  const openForm = (width, height) => {
    cy.viewport(width, height);
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit(`${base}&view=topic&layout=create&catid=3`);
    cy.editor_ready();
    cy.editor_instance().then(({ editor }) => cy.wrap(Cypress.$(editor.ui.view.toolbar.element)).as('toolbar'));
  };

  const top = (element) => element.getBoundingClientRect().top;

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value;
    });
    cy.readFile(params).then((text) => {
      old.params = text;
      cy.writeFile(params, set(set(text, 'editorType', 'ckeditor'), 'editorButtons', ''));
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  after(() => {
    cy.then(() => {
      if (old.params !== undefined) {
        cy.writeFile(params, old.params);
      }
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
    cy.then(() => cy.kunena_setOption('template', old.template ?? null));
  });

  it('is one row, and the other buttons work from the "more" menu', () => {
    openForm(375, 800);
    cy.get('@toolbar').find('.ck-toolbar__grouped-dropdown').should('be.visible');
    cy.get('@toolbar').should(($toolbar) => {
      const buttons = $toolbar.find('> .ck-toolbar__items > :not(.ck-toolbar__separator), > .ck-toolbar__grouped-dropdown').filter(':visible').get();
      const tops = buttons.map(top);

      expect(buttons.length, 'the buttons of the row').to.be.greaterThan(3);
      expect(Math.max(...tops) - Math.min(...tops), 'the difference between their tops').to.be.lessThan(5);
    });

    cy.document().then((doc) => doc.addEventListener('shown.bs.modal', cy.stub().as('shown')));
    cy.get('@toolbar').find('.ck-toolbar__grouped-dropdown > .ck-dropdown__button').click();
    cy.get('@toolbar').find('.ck-toolbar__grouped-dropdown [data-kunena-button="polls"]').should('be.visible');
    cy.get('@toolbar').find('.ck-toolbar__grouped-dropdown [data-kunena-button="emoticons"]').should('be.visible').click();
    cy.get('@shown').should('have.been.calledOnce');
    cy.get('.kunena-editor-dialog.show .kunena-emoticons button').should('be.visible');
  });

  it('shows all the buttons on a wide screen, those of Kunena on a lower row', () => {
    openForm(1200, 900);
    cy.get('@toolbar').find('.ck-toolbar__grouped-dropdown').should('not.exist');
    cy.editor_button('Bold').then(($bold) => {
      cy.editor_button('spoiler').should('be.visible').and(($spoiler) => {
        expect(top($spoiler[0]), 'the top of the spoiler button').to.be.at.least($bold[0].getBoundingClientRect().bottom);
      });
    });
  });
});
