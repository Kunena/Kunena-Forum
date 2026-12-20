# The birthdate in the profile of new users

> **Label:** `feature` · **Since:** Kunena 8.0 · **For:** Administrators · **Issue:** [#10569](https://github.com/Kunena/Kunena-Forum/issues/10569)

Choose what the profile of a new user shows of his birthdate: the age, the birthdate, the birthday or nothing.

Every user has the setting *Display Age Or Birthdate* in his own profile. The option *Display Age Or Birthdate (New Users)* sets the choice
with which a new profile starts.

## How it works

- There are four choices, the same as in the profile:
  - **Age**: the age in years.
  - **Birthdate**: the full date, with the year.
  - **Day and month only (birthday)**: the date without the year.
  - **Hidden**: nothing.
- The option is used whenever Kunena makes a profile: at the first save of a user, and by the tools which add the missing profiles
  (*Synchronize Users*, the recount of the statistics and the sample data).
- A user can change the choice in the settings of his own profile at any time.
- Existing users are not changed, neither by the update nor by a change of the option.
- A new installation starts with *Day and month only (birthday)*.
- An upgraded forum keeps *Birthdate* for its new users, as before: the update stores this choice once. This is also so for a forum which
  comes from 8.0 Beta 1. Change the option to use another choice.

## Options

| Option | Where | Default |
| --- | --- | --- |
| Display Age Or Birthdate (New Users) | Kunena configuration, *Users and profiles* › *Profiles* | Day and month only (birthday); Birthdate on an upgraded forum |

---

[← All the new features of Kunena 8.0](../README.md)
