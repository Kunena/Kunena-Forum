// With the personal text off in the configuration the form has no field for it: each save of the profile emptied the text of the
// user for good (it was gone when the option came back), and a request could still set one.
describe('Kunena profile: the personal text with the option off', () => {
  const base = '/index.php?option=com_kunena';
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  const text = `Cypress personal ${Date.now()}`;
  const old = {};

  before(() => {
    cy.task('queryDB', `SELECT personalText, location FROM #__kunena_users WHERE userid = ${user.id}`).then((rows) => {
      old.text = rows[0].personalText;
      old.location = rows[0].location;
    });
    cy.kunena_setOption('personal', '0').then((value) => {
      old.personal = value ?? null;
    });
    cy.task('queryDB', `UPDATE #__kunena_users SET personalText = '${text}' WHERE userid = ${user.id}`);
  });

  after(() => {
    cy.kunena_setOption('personal', old.personal);
    const quote = (value) => (value === null ? 'NULL' : `'${String(value).replaceAll('\\', '\\\\').replaceAll("'", "\\'")}'`);

    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_users SET personalText = ${quote(old.text)}, location = ${quote(old.location)} WHERE userid = ${user.id}`));
  });

  it('keeps the text of the user', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({ method: 'POST', url: `${base}&view=user&task=save`, form: true, body: { userid: user.id, location: 'Somewhere', [token]: '1' }, failOnStatusCode: false, followRedirect: false });
    });

    cy.task('queryDB', `SELECT personalText FROM #__kunena_users WHERE userid = ${user.id}`).its('0.personalText').should('eq', text);
  });
});
