// The form of the profile has its fields in tabs. A field which the browser refuses in a hidden tab stopped the save without any message: a website typed as the
// help says it ("www.example.com") was such a field.
describe('Kunena profile: a refused field in a hidden tab', () => {
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  let old;

  before(() => {
    cy.task('queryDB', `SELECT websiteurl FROM #__kunena_users WHERE userid = ${user.id}`).then((rows) => {
      old = rows[0].websiteurl;
    });
  });

  after(() => {
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_users SET websiteurl = ${old === null ? 'NULL' : `'${old}'`} WHERE userid = ${user.id}`));
  });

  beforeEach(() => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.visit('/index.php?option=com_kunena&view=user&layout=edit');
  });

  it('saves a website without http:// from another tab', () => {
    cy.get('#UserEdit [href="#editprofile"]').click();
    cy.get('#social-url').should('be.visible').clear().type('www.example.com');
    cy.get('#UserEdit li a').first().click();
    cy.get('#social-url').should('not.be.visible');
    cy.get('#kuserform button[type="submit"]').first().click();
    cy.contains('#system-message-container', 'Your profile has been saved').should('be.visible');
    cy.task('queryDB', `SELECT websiteurl FROM #__kunena_users WHERE userid = ${user.id}`).then((rows) => {
      expect(rows[0].websiteurl).to.contain('www.example.com');
    });
  });

  it('opens the tab of a birthdate after today', () => {
    cy.get('#birthdate-input').invoke('val', '2999-01-01');
    cy.get('#UserEdit li a').first().click();
    cy.get('#kuserform button[type="submit"]').first().click();
    cy.get('#birthdate-input').should('be.visible').and('have.focus');
  });
});
