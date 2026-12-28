// An announcement has no trash: one click on "Delete", or on the cross of the list (next to the pencil), deleted it for good without a question.
describe('Kunena announcements: a question before the deletion', () => {
  const title = `Cypress confirm ${Date.now()}`;
  const count = () => cy.task('queryDB', `SELECT id FROM #__kunena_announcement WHERE title = '${title}'`).its('length');

  beforeEach(() => {
    cy.task('queryDB', `INSERT INTO #__kunena_announcement (title, created_by, sdescription, description, created, published, publish_up, publish_down, ordering, showdate) VALUES ('${title}', 0, 'Text', '', '2026-01-01 00:00:00', 1, '1000-01-01 00:00:00', '1000-01-01 00:00:00', 0, 1)`);
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
  });

  after(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_announcement WHERE title LIKE 'Cypress confirm %'`);
  });

  it('asks on the list, and deletes after a yes only', () => {
    let answer = false;
    const asked = [];
    cy.on('window:confirm', (text) => {
      asked.push(text);

      return answer;
    });
    cy.visit('/index.php?option=com_kunena&view=announcement&layout=listing');
    cy.contains('tr', title).find('[data-kunena-item-task="delete"]').click();
    cy.contains('tr', title).should('exist').then(() => {
      expect(asked, 'the question').to.have.length(1);
      answer = true;
    });
    count().should('eq', 1);
    cy.contains('tr', title).find('[data-kunena-item-task="delete"]').click();
    cy.contains('tr', title).should('not.exist');
    count().should('eq', 0);
  });

  it('asks before the chosen announcements are deleted with "Go"', () => {
    let answer = false;
    const asked = [];
    cy.on('window:confirm', (text) => {
      asked.push(text);

      return answer;
    });
    cy.visit('/index.php?option=com_kunena&view=announcement&layout=listing');
    cy.contains('tr', title).find('input[type="checkbox"]').check();
    cy.get('#kchecktask').select('delete');
    cy.get('[name="kcheckgo"]').click().then(() => {
      expect(asked, 'the question').to.have.length(1);
      answer = true;
    });
    count().should('eq', 1);
    cy.get('[name="kcheckgo"]').click();
    cy.contains('tr', title).should('not.exist');
    count().should('eq', 0);
  });

  it('asks on the page of the announcement', () => {
    const asked = [];
    cy.on('window:confirm', (text) => {
      asked.push(text);

      return false;
    });
    cy.task('queryDB', `SELECT id FROM #__kunena_announcement WHERE title = '${title}'`).then(([row]) => {
      cy.visit(`/index.php?option=com_kunena&view=announcement&id=${row.id}`);
    });
    cy.get('a[data-kunena-confirm][href*="delete"]').click().then(() => {
      expect(asked, 'the question').to.have.length(1);
    });
    count().should('eq', 1);
  });
});
