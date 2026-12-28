// The buttons of the backend user list which delete (the accounts, the category subscriptions, the topic subscriptions) ask first,
// as the other deletes of the backend: one click deleted the accounts of Joomla, with their data of the forum, which cannot be
// undone.
describe('Kunena backend users: the deletes ask first', () => {
  it('asks before it deletes', () => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_kunena&view=users');

    ['users.remove', 'users.removecatsubscriptions', 'users.removetopicsubscriptions'].forEach((task) => {
      cy.get(`joomla-toolbar-button[task="${task}"]`).should('have.attr', 'confirm-message').and('not.be.empty');
    });
  });

  // The files of the attachments, the folder of a template and all its settings went at one click too.
  it('asks before it deletes attachments, a template or its settings', () => {
    const page = '/administrator/index.php?option=com_kunena&view=';

    cy.doAdministratorLogin();

    [['attachments', 'attachments.delete'], ['templates', 'template.uninstall'], ['template&layout=edit&name=aurelia', 'template.restore']].forEach(([view, task]) => {
      cy.visit(page + view);
      cy.get(`joomla-toolbar-button[task="${task}"]`).should('have.attr', 'confirm-message').and('match', /^Are you sure/);
    });
  });

  it('names the lists in the form of a user', () => {
    cy.doAdministratorLogin();
    cy.task('queryDB', 'SELECT id FROM #__users ORDER BY id LIMIT 1').then((rows) => {
      cy.visit(`/administrator/index.php?option=com_kunena&view=user&layout=edit&userid=${rows[0].id}`);
    });

    ['moderator', 'kforums', 'newOrder', 'newRank', 'khidemail', 'kdisplayagebirthdate', 'kshowonline', 'kcansubscribe', 'kuserlisttime'].forEach((id) => {
      cy.get(`label[for="${id}"]`).should('have.length', 1);
      cy.get(`select#${id}`).should('have.length', 1);
    });
  });
});
