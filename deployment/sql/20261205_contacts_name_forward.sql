UPDATE `5kcrm_admin_field`
SET `is_unique` = 0
WHERE `types` = 'crm_contacts'
  AND `types_id` = 0
  AND `field` = 'name'
  AND `is_unique` = 1;
