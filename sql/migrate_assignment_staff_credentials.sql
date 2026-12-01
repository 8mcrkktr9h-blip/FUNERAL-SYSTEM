ALTER TABLE `staff`
  MODIFY `username` varchar(50) DEFAULT NULL,
  MODIFY `email` varchar(25) DEFAULT NULL,
  MODIFY `password` varchar(255) DEFAULT NULL;

UPDATE `staff`
SET `username` = NULL,
    `email` = NULL,
    `password` = NULL,
    `remember_token` = NULL
WHERE `role` IN ('driver', 'helper', 'embalmer');
