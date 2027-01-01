-- Idempotent baseline RBAC catalogue. Apply after migration 0001.
INSERT IGNORE INTO roles(code,label) VALUES
 ('owner','Owner / Super Admin'),('operations','Operations'),('finance','Finance'),
 ('compliance_support','Compliance & Support'),('auditor','Read-only Auditor');
INSERT IGNORE INTO permissions(code,description) VALUES
 ('dashboard.read','View operational dashboard'),
 ('customers.read','View customer records'),('customers.manage','Manage customer status'),
 ('deposits.read','View crypto deposits'),('deposits.review','Resolve deposit exceptions'),
 ('gift_cards.read','View gift-card trades'),('gift_cards.review','Review gift-card trades'),
 ('withdrawals.read','View withdrawal requests'),('withdrawals.approve','Approve or reject withdrawals'),
 ('treasury.read','View treasury and reconciliation'),('treasury.manage','Manage treasury reconciliation'),
 ('pricing.read','View pricing configuration'),('pricing.manage','Manage pricing rules'),
 ('catalogue.manage','Manage assets, networks and catalogues'),
 ('support.manage','Manage support cases'),
 ('content.manage','Manage public content and media'),
 ('security.read','View security events and sessions'),('security.manage','Manage access and security controls'),
 ('mfa.recover','Perform approved MFA recovery'),('reports.read','View operational reports'),
 ('audit.read','View audit events'),('settings.manage','Manage platform settings');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT r.id,p.id FROM roles r CROSS JOIN permissions p WHERE r.code='owner';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.read','customers.read','deposits.read','deposits.review','gift_cards.read','gift_cards.review','withdrawals.read','support.manage','reports.read')
 WHERE r.code='operations';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.read','withdrawals.read','withdrawals.approve','treasury.read','treasury.manage','pricing.read','pricing.manage','reports.read')
 WHERE r.code='finance';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code IN
 ('customers.read','gift_cards.read','gift_cards.review','support.manage','security.read','mfa.recover','reports.read')
 WHERE r.code='compliance_support';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.read','customers.read','deposits.read','gift_cards.read','withdrawals.read','treasury.read','pricing.read','security.read','reports.read','audit.read')
 WHERE r.code='auditor';
