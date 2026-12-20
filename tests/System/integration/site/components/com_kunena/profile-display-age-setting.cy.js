// The setting "Display Age Or Birthdate" of the profile (the tab Settings of the edit page) was never saved: the form sends
// displayagebirthdate, the save read displayAgeBirthdate (the keys of the request are case sensitive), so every save stored 1
// (Birthdate) and a member who chose "Age" found "Birthdate" again. The choices 2 (birthday) and 3 (hidden) of Kunena 7.1 showed the
// whole birthdate. The member sees his own profile as the others do.
describe('Kunena profile settings: Display Age Or Birthdate', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const username = `ci-bday-${stamp}`;
  const password = 'ci-user-17082005-x';
  let id;

  const save = (fields) => cy.request(`${base}&view=home`).then((page) => {
    const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)?.[1] ?? 'x';

    return cy.request({ method: 'POST', url: `${base}&view=user&task=save`, form: true, body: { ...fields, [token]: '1' }, failOnStatusCode: false, followRedirect: false });
  });

  beforeEach(() => {
    // A user of its own (the password of ci-user): the save writes his whole forum profile.
    cy.task(
      'queryDB',
      `INSERT INTO #__users (name, username, email, password, block, sendEmail, registerDate, lastvisitDate, activation, params, lastResetTime, resetCount, otpKey, otep, requireReset, authProvider) SELECT 'CI Birthday', '${username}', '${username}@example.com', password, 0, 0, NOW(), NULL, '', '{}', NULL, 0, '', '', 0, '' FROM #__users WHERE id = 798`,
    ).then((result) => {
      id = result.insertId;
      cy.task('queryDB', `INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (${id}, 2)`);
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_users WHERE userid = ${id}`);
    cy.task('queryDB', `DELETE FROM #__user_usergroup_map WHERE user_id = ${id}`);
    cy.task('queryDB', `DELETE FROM #__users WHERE id = ${id}`);
  });

  // The age of somebody born on 2000-06-15, in UTC as on the site.
  const age = () => {
    const now = new Date();

    return now.getUTCFullYear() - 2000 - (now.getUTCMonth() < 5 || (now.getUTCMonth() === 5 && now.getUTCDate() < 15) ? 1 : 0);
  };

  // The rows "Birthdate" and "Age" of the profile page (Agora: dt and dd, Aurelia: strong and span).
  const rows = (body) => [...new DOMParser().parseFromString(body, 'text/html').querySelectorAll('dt, li > strong')]
    .map((label) => ({ label: label.textContent.replace(':', '').trim(), value: label.nextElementSibling }))
    .filter(({ label }) => ['Age', 'Birthdate'].includes(label))
    .map(({ label, value }) => ({ label, text: value.textContent.trim(), html: value.innerHTML }));

  [
    { choice: 0, name: 'Age', label: 'Age', text: () => String(age()) },
    { choice: 1, name: 'Birthdate', label: 'Birthdate', text: () => '15 Jun 2000' },
    { choice: 2, name: 'Birthday', label: 'Birthdate', text: () => '15 Jun' },
    { choice: 3, name: 'Hidden' },
  ].forEach(({ choice, name, label, text }) => {
    it(`saves the choice "${name}" and shows it on his own profile`, () => {
      cy.then(() => cy.doFrontendLogin(username, password, false));
      cy.then(() => save({ userid: id, birthdate: '2000-06-15', hidemail: 1, showonline: 1, displayagebirthdate: choice }));
      cy.then(() => cy.task('queryDB', `SELECT displayAgeBirthdate, CAST(birthdate AS CHAR) AS birthdate FROM #__kunena_users WHERE userid = ${id}`)).then((saved) => {
        expect(saved.length, 'the profile of the user').to.eq(1);
        expect(Number(saved[0].displayAgeBirthdate), `the choice "${name}"`).to.eq(choice);
        expect(saved[0].birthdate, 'the birthdate').to.eq('2000-06-15');
      });

      cy.then(() => cy.request(`${base}&view=user&userid=${id}`)).then((page) => {
        expect(page.body, 'the profile of the user').to.include(username);

        const shown = rows(page.body);

        if (!label) {
          expect(shown, 'no row of the birthdate or the age').to.deep.eq([]);
          expect(page.body, 'the birthdate').not.to.include('15 Jun');

          return;
        }

        expect(shown.map((row) => [row.label, row.text]), 'the row of the profile').to.deep.eq([[label, text()]]);

        if (choice !== 1) {
          expect(shown[0].html, 'no tooltip with the time since the birthdate').not.to.include('title=');
          expect(page.body, 'the full date').not.to.include('15 Jun 2000');
        }
      });
    });
  });
});
