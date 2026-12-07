-- ============================================================================
-- Brighton Decor — Optional Sample Test Data (DO NOT import into production)
-- ============================================================================

INSERT INTO `appointments` (
  `reference_code`, `lead_type`, `customer_name`, `customer_email`, `customer_phone`,
  `service_type`, `preferred_date`, `preferred_time`, `property_address`, `notes`,
  `status`, `submission_hash`, `admin_email_sent`, `customer_email_sent`
) VALUES (
  'BD-TEST0001',
  'measurement',
  'Sample Customer',
  'sample.customer@example.com',
  '+13065550199',
  'Window Blinds (Roller, Zebra, Honeycomb)',
  DATE_ADD(CURDATE(), INTERVAL 3 DAY),
  'Morning (9:00 AM - 12:00 PM)',
  '123 Sample Crescent, Saskatoon, SK',
  'Sample appointment record for staging/QA verification only.',
  'pending_confirmation',
  SHA2('sample.customer@example.com|measurement', 256),
  0,
  0
);

INSERT INTO `contact_messages` (
  `reference_code`, `inquiry_type`, `customer_name`, `customer_email`, `customer_phone`,
  `subject`, `service_interest`, `product_id`, `product_name`, `message`,
  `status`, `submission_hash`, `admin_email_sent`, `customer_email_sent`
) VALUES (
  'BD-MSG00001',
  'quote',
  'Sample Enquiry',
  'sample.enquiry@example.com',
  '+13065550188',
  'Product Quote: Zebra Blinds',
  'Window Blinds',
  'zebra',
  'Zebra Blinds',
  'Sample enquiry message requesting quote details for 4 living room windows.',
  'new',
  SHA2('sample.enquiry@example.com|quote', 256),
  0,
  0
);
