// The dates of the filter of the logs are whole days: from the start of the first day to the end of the last one, in the time
// zone of the admin (as the list shows the times). The stop was the start of its day, so the entries of that day were left out,
// and a start and a stop on the same day always gave an empty list.
describe('Kunena backend logs: the filter of the dates', () => {
  const admin = '/administrator/index.php?option=com_kunena&view=logs';
  const ip = `10.53.${Date.now() % 250}.${Date.now() % 200}`;
  let today = '';

  beforeEach(() => {
    // An entry of now; the day of now in the time zone of the test site (UTC).
    cy.task('queryDB', `INSERT INTO #__kunena_logs (type, user_id, category_id, topic_id, target_user, ip, time, operation, data) VALUES (1, 797, 0, 0, 0, '${ip}', UNIX_TIMESTAMP(), 'LOG_TOPIC_STICKY', '{}')`);
    // As a text: a date of the database is a date of JavaScript at the local midnight, a day earlier in UTC.
    cy.task('queryDB', "SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d') AS day").then((rows) => {
      today = rows[0].day;
    });
    cy.doAdministratorLogin();
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_logs WHERE ip = '${ip}'`);
    // The filters stay in the session.
    cy.request(`${admin}&filter[time_start]=&filter[time_stop]=&filter[search]=&group_ip=0`);
  });

  // The list grouped by a column has one row for each value, with the number of its entries: the choice was kept in the session,
  // but the list was not grouped (the count was 0 and the other columns empty) until the choice was taken back.
  it('groups the entries by their address', () => {
    cy.task('queryDB', `INSERT INTO #__kunena_logs (type, user_id, category_id, topic_id, target_user, ip, time, operation, data) VALUES (1, 797, 0, 0, 0, '${ip}', UNIX_TIMESTAMP(), 'LOG_TOPIC_STICKY', '{}')`);
    cy.request(`${admin}&group_ip=1&filter[search]=${ip}&list[limit]=100`).its('body').then((body) => {
      // The part before the first row has the address too (the search field).
      const rows = String(body).split('<tr').slice(1).filter((row) => row.includes(ip));

      expect(rows, 'one row for the address').to.have.length(1);
      expect(rows[0].replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' '), 'the number of its entries').to.match(/(^| )2 /);
    });
    cy.request(`${admin}&group_ip=0&filter[search]=`);
  });

  it('lists the entries of the day of the stop', () => {
    cy.then(() => cy.request(`${admin}&filter[time_start]=${today}&filter[time_stop]=${today}&list[limit]=100`))
      .its('body').should('include', ip);
  });
});
