-- The rank of a user holds the id of every rank: it ended at 127, a rank with a higher id was an error or another rank.
ALTER TABLE `#__kunena_users` MODIFY `rank` mediumint NOT NULL default '0';
