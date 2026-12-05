// A signature may have as many characters as the option says, and the field stops typing there. The browser sends each line break as two
// characters: a signature of the full length with line breaks lost its last characters, without a word.
describe('Kunena profile: a signature of the full length with line breaks', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const text = `${'a'.repeat(20)}\n${'b'.repeat(20)}\n${'c'.repeat(8)}`;

  before(() => {
    cy.kunena_setOption('maxSig', '50').then((value) => {
      old.maxSig = value ?? null;
    });
    cy.kunena_setOption('signature', '1').then((value) => {
      old.signature = value ?? null;
    });
    cy.task('queryDB', 'SELECT signature FROM #__kunena_users WHERE userid = 798').then((rows) => {
      old.text = rows[0].signature ?? '';
    });
  });

  after(() => {
    cy.kunena_setOption('maxSig', old.maxSig);
    cy.kunena_setOption('signature', old.signature);
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_users SET signature = '${old.text.replace(/'/g, "\\'")}' WHERE userid = 798`));
  });

  it('is saved whole', () => {
    expect(text, 'the signature').to.have.length(50);
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.request(`${base}&view=home`).then((page) => cy.request({
      method: 'POST',
      url: `${base}&view=user&task=save`,
      form: true,
      body: { userid: 798, signature: text.replace(/\n/g, '\r\n'), [/name="([0-9a-f]{32})" value="1"/.exec(page.body)[1]]: '1' },
      failOnStatusCode: false,
      followRedirect: false,
    }));
    cy.task('queryDB', 'SELECT signature FROM #__kunena_users WHERE userid = 798').then((rows) => expect(rows[0].signature.replace(/\r\n/g, '\n')).to.equal(text));
  });
});
