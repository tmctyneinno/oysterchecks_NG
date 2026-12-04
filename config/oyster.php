<?php

/*
|--------------------------------------------------------------------------
| OysterChecks domain dictionary
|--------------------------------------------------------------------------
|
| Single source of truth for the platform's roles, permissions and the
| enumerated values used across every GRC module. These values mirror the
| OysterChecks web app (https://preview.oysterchecks.com) so the admin
| dashboard, the database and the public API all speak the same language.
|
*/

$read = [
    'alerts:read', 'ccm:read', 'risk:read', 'controls:read', 'compliance:read', 'governance:read',
    'assurance:read', 'audit:read', 'csa:read', 'aml:read', 'hr:read', 'security:read', 'tprm:read',
    'incidents:read', 'esg:read', 'programme:read', 'integrations:read', 'auditlog:read', 'finance:read',
];

$except = fn (array $list, string ...$remove) => array_values(array_diff($list, $remove));

return [

    'brand' => [
        'name' => 'OysterChecks',
        'tagline' => 'Governance, risk, compliance and assurance platform.',
        'frontend_url' => env('OYSTER_FRONTEND_URL', 'https://preview.oysterchecks.com'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Platform roles (frontend users, not super admins)
    |--------------------------------------------------------------------------
    */
    'roles' => [
        'CRO' => [
            'label' => 'Chief Risk Officer', 'landing' => '/dashboard', 'scope' => 'all',
            'permissions' => array_merge($read, ['dashboard:exec', 'reports:board', 'risk:write', 'alerts:act', 'alerts:close', 'assurance:write', 'pii:view']),
            'restricted' => 'None (full read access)',
        ],
        'CCO' => [
            'label' => 'Chief Compliance Officer', 'landing' => '/compliance', 'scope' => 'all',
            'permissions' => array_merge($except($read, 'finance:read'), ['dashboard:exec', 'reports:board', 'alerts:act', 'alerts:close', 'ccm:manage', 'compliance:write', 'regreport:submit', 'governance:write', 'policy:approve', 'controls:write', 'incidents:write', 'tprm:write', 'esg:write', 'assurance:write', 'pii:view']),
            'restricted' => 'Executive financial metrics',
        ],
        'MLRO' => [
            'label' => 'MLRO / AML Lead', 'landing' => '/aml', 'scope' => 'all',
            'permissions' => ['alerts:read', 'alerts:act', 'alerts:close', 'ccm:read', 'risk:read', 'controls:read', 'compliance:read', 'governance:read', 'aml:read', 'aml:write', 'sar:submit', 'incidents:read', 'incidents:write', 'tprm:read', 'pii:view'],
            'restricted' => 'Board-level financials; HR data',
        ],
        'AML_ANALYST' => [
            'label' => 'AML Analyst', 'landing' => '/aml', 'scope' => 'all',
            'permissions' => ['alerts:read', 'alerts:act', 'ccm:read', 'aml:read', 'aml:write', 'governance:read', 'incidents:read', 'incidents:write', 'pii:view'],
            'restricted' => 'SAR submission; HR data; financials',
        ],
        'COMPLIANCE_OFFICER' => [
            'label' => 'Compliance Officer', 'landing' => '/alerts', 'scope' => 'all',
            'permissions' => ['alerts:read', 'alerts:act', 'ccm:read', 'risk:read', 'controls:read', 'compliance:read', 'compliance:write', 'governance:read', 'assurance:read', 'csa:read', 'aml:read', 'incidents:read', 'incidents:write', 'tprm:read', 'tprm:write', 'esg:read', 'pii:view'],
            'restricted' => 'Regulatory submission; HR data; financials',
        ],
        'AUDIT' => [
            'label' => 'Head of Internal Audit', 'landing' => '/assurance', 'scope' => 'all',
            'permissions' => array_merge($except($read, 'aml:read', 'hr:read', 'finance:read'), ['dashboard:exec', 'reports:board', 'alerts:act', 'assurance:write', 'audit:write']),
            'restricted' => 'AML case details; HR vetting data',
        ],
        'CISO' => [
            'label' => 'CISO', 'landing' => '/ccm', 'scope' => 'all',
            'permissions' => ['alerts:read', 'alerts:act', 'alerts:close', 'ccm:read', 'risk:read', 'controls:read', 'controls:write', 'compliance:read', 'governance:read', 'security:read', 'security:write', 'incidents:read', 'incidents:write', 'tprm:read', 'integrations:read'],
            'restricted' => 'AML case data; regulatory submissions',
        ],
        'HR' => [
            'label' => 'HR Director', 'landing' => '/vetting', 'scope' => 'all',
            'permissions' => ['alerts:read', 'alerts:act', 'governance:read', 'hr:read', 'hr:write', 'incidents:read', 'incidents:write', 'pii:view'],
            'restricted' => 'Financial/AML data; risk register',
        ],
        'BU_MANAGER' => [
            'label' => '1st Line BU Manager', 'landing' => '/csa', 'scope' => 'bu',
            'permissions' => ['alerts:read', 'alerts:act', 'controls:read', 'governance:read', 'csa:read', 'csa:submit', 'incidents:read', 'incidents:write'],
            'restricted' => 'All 2nd/3rd line views; AML',
        ],
        'BOARD' => [
            'label' => 'Board / Executive Committee', 'landing' => '/dashboard', 'scope' => 'all',
            'permissions' => ['dashboard:exec', 'finance:read', 'reports:board', 'alerts:read', 'risk:read', 'compliance:read', 'assurance:read', 'esg:read', 'programme:read'],
            'restricted' => 'Operational detail and PII',
        ],
        'ADMIN' => [
            'label' => 'Platform Administrator', 'landing' => '/admin/users', 'scope' => 'all',
            'permissions' => ['users:manage', 'auditlog:read', 'integrations:read', 'integrations:manage', 'programme:read', 'programme:write', 'ccm:read', 'ccm:manage'],
            'restricted' => 'Business data and PII',
        ],
    ],

    'permissions' => [
        'dashboard:exec' => 'Executive dashboard', 'reports:board' => 'Board pack', 'finance:read' => 'Financial metrics',
        'alerts:read' => 'View alerts', 'alerts:act' => 'Work alerts', 'alerts:close' => 'Sign off alert closure',
        'ccm:read' => 'View CCM rules', 'ccm:manage' => 'Manage CCM rules',
        'risk:read' => 'View risk register', 'risk:write' => 'Edit risk register',
        'controls:read' => 'View controls', 'controls:write' => 'Edit controls',
        'compliance:read' => 'View obligations', 'compliance:write' => 'Edit obligations', 'regreport:submit' => 'Submit regulatory returns',
        'governance:read' => 'View policies', 'governance:write' => 'Edit policies', 'policy:approve' => 'Approve policies',
        'assurance:read' => 'View assurance', 'assurance:write' => 'Edit assurance', 'audit:read' => 'View internal audit', 'audit:write' => 'Edit internal audit',
        'csa:read' => 'View CSA', 'csa:submit' => 'Submit CSA',
        'aml:read' => 'View AML', 'aml:write' => 'Work AML cases', 'sar:submit' => 'Decide and submit SARs',
        'hr:read' => 'View vetting', 'hr:write' => 'Edit vetting',
        'security:read' => 'View access reviews', 'security:write' => 'Perform access reviews',
        'tprm:read' => 'View suppliers', 'tprm:write' => 'Edit suppliers',
        'incidents:read' => 'View incidents', 'incidents:write' => 'Edit incidents',
        'esg:read' => 'View ESG', 'esg:write' => 'Edit ESG',
        'programme:read' => 'View programme', 'programme:write' => 'Edit programme',
        'integrations:read' => 'View integrations', 'integrations:manage' => 'Manage integrations',
        'auditlog:read' => 'View audit log', 'users:manage' => 'Manage users', 'pii:view' => 'View personal data',
    ],

    /*
    |--------------------------------------------------------------------------
    | Enumerations (value => label) used across modules
    |--------------------------------------------------------------------------
    */
    'enums' => [
        'severity' => ['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],

        'alert_status' => ['open' => 'Open', 'acknowledged' => 'Acknowledged', 'investigating' => 'Investigating', 'escalated' => 'Escalated', 'pending_closure' => 'Pending closure', 'closed' => 'Closed'],
        'alert_source' => ['ccm' => 'CCM rule', 'kri' => 'KRI breach', 'manual' => 'Manual'],
        'alert_module' => array_combine($m = ['AML / KYC', 'AML / SAR', 'Transaction Monitoring', 'Workforce Vetting', 'IAM / Security', 'Regulatory Reporting', 'Combined Assurance', 'Internal Audit', 'Controls Library', 'Enterprise Risk'], $m),
        'escalation_role' => ['CONTROL_OWNER' => 'Control owner', 'COMPLIANCE' => 'Compliance', 'MLRO' => 'MLRO', 'CCO' => 'CCO', 'CRO' => 'CRO', 'CISO' => 'CISO', 'HR' => 'HR', 'AUDIT' => 'Internal Audit', 'BU_MANAGER' => '1st line manager', 'LEGAL' => 'Legal', 'CTO' => 'CTO', 'HEAD_OF_AUDIT' => 'Head of Audit', 'BOARD_AUDIT_COMMITTEE' => 'Board Audit Committee', 'STEERING_COMMITTEE' => 'Steering Committee'],

        'ccm_state' => ['pass' => 'Pass', 'warn' => 'Warning', 'fail' => 'Fail'],
        'ccm_evaluator' => [
            'unverified_onboarding' => 'Unverified onboarding (KYC age)', 'unscreened_high_value' => 'Unscreened high-value payments',
            'sar_overdue' => 'SAR decision overdue', 'edd_incomplete' => 'EDD incomplete', 'kyc_expired' => 'KYC expired',
            'new_starter_vetting' => 'New starter vetting', 'privileged_access_review' => 'Privileged access review',
            'reg_report_deadline' => 'Regulatory report deadline', 'csa_overdue' => 'CSA overdue',
            'audit_rec_overdue' => 'Audit recommendation overdue', 'anomalous_volume' => 'Anomalous volume', 'control_double_fail' => 'Control failed twice',
        ],
        'data_source' => array_combine($d = ['CRM (Salesforce)', 'Core Banking (Kafka)', 'AML case management', 'HR (Workday)', 'Active Directory (Graph API)', 'Regulatory calendar', 'CSA portal', 'Audit management system', 'Automated control testing'], $d),

        'risk_category' => array_combine($c = ['Financial Crime', 'Cyber & Data', 'Regulatory', 'Operational', 'People', 'Model', 'Conduct', 'Strategic', 'Credit', 'Market'], $c),
        'risk_treatment' => ['mitigate' => 'Mitigate', 'accept' => 'Accept', 'transfer' => 'Transfer', 'avoid' => 'Avoid'],
        'risk_status' => ['open' => 'Open', 'monitoring' => 'Monitoring', 'closed' => 'Closed'],
        'risk_band' => ['critical' => 'Critical', 'high' => 'High', 'moderate' => 'Moderate', 'low' => 'Low'],
        'scale' => [1 => '1 - Very low', 2 => '2 - Low', 3 => '3 - Medium', 4 => '4 - High', 5 => '5 - Very high'],
        'kri_status' => ['green' => 'Green', 'amber' => 'Amber', 'red' => 'Red'],

        'control_type' => ['preventive' => 'Preventive', 'detective' => 'Detective', 'corrective' => 'Corrective'],
        'control_frequency' => ['continuous' => 'Continuous', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'annual' => 'Annual'],
        'effectiveness' => ['effective' => 'Effective', 'partially_effective' => 'Partially effective', 'ineffective' => 'Ineffective', 'not_tested' => 'Not tested'],
        'test_result' => ['pass' => 'Pass', 'fail' => 'Fail'],
        'test_method' => ['automated' => 'Automated', 'manual' => 'Manual'],

        'obligation_source' => ['regulation' => 'Regulation', 'law' => 'Law', 'standard' => 'Standard', 'internal_policy' => 'Internal policy'],
        'obligation_status' => ['compliant' => 'Compliant', 'partial' => 'Partial', 'non_compliant' => 'Non-compliant', 'not_assessed' => 'Not assessed'],
        'regulator' => array_combine($r = ['FCA', 'PRA', 'ICO', 'NCA', 'OFSI', 'HM Treasury / FCA', 'Home Office', 'SFO', 'CBN', 'SEC Nigeria', 'NFIU', 'NDPC'], $r),
        'report_frequency' => array_combine($f = ['Monthly', 'Quarterly', 'Half-yearly', 'Annual', 'Ad hoc'], $f),
        'report_state' => ['upcoming' => 'Upcoming', 'prepared' => 'Prepared', 'submitted' => 'Submitted', 'overdue' => 'Overdue'],

        'policy_status' => ['draft' => 'Draft', 'in_review' => 'In review', 'approved' => 'Approved', 'retired' => 'Retired'],

        'assurance_line' => [1 => '1st line', 2 => '2nd line', 3 => '3rd line'],
        'assurance_provider' => ['management' => 'Management', 'compliance' => 'Compliance', 'risk' => 'Risk', 'internal_audit' => 'Internal audit', 'external_audit' => 'External audit', 'regulator' => 'Regulator'],
        'assurance_type' => ['csa' => 'Self-assessment', 'review' => 'Review', 'monitoring' => 'Monitoring', 'testing' => 'Testing', 'audit' => 'Audit'],
        'activity_status' => ['planned' => 'Planned', 'in_progress' => 'In progress', 'complete' => 'Complete'],
        'assurance_rating' => ['satisfactory' => 'Satisfactory', 'needs_improvement' => 'Needs improvement', 'unsatisfactory' => 'Unsatisfactory'],
        'engagement_status' => ['planned' => 'Planned', 'fieldwork' => 'Fieldwork', 'reporting' => 'Reporting', 'closed' => 'Closed'],
        'finding_rating' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],
        'finding_status' => ['open' => 'Open', 'closed' => 'Closed'],
        'csa_result' => ['effective' => 'Effective', 'partially_effective' => 'Partially effective', 'ineffective' => 'Ineffective'],

        'customer_type' => ['individual' => 'Individual', 'entity' => 'Entity'],
        'customer_risk' => ['standard' => 'Standard', 'enhanced' => 'Enhanced', 'high' => 'High'],
        'country_risk' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'],
        'kyc_status' => ['pending' => 'Pending', 'verified' => 'Verified', 'expired' => 'Expired', 'rejected' => 'Rejected'],
        'sanctions_status' => ['pending' => 'Pending', 'clear' => 'Clear', 'potential_match' => 'Potential match', 'confirmed_match' => 'Confirmed match'],
        'edd_status' => ['not_required' => 'Not required', 'required' => 'Required', 'in_progress' => 'In progress', 'complete' => 'Complete'],
        'business_type' => array_combine($b = ['Software', 'Wholesale trade', 'Commodities', 'Investment', 'Property', 'Logistics', 'Retail', 'Oil & Gas', 'Agriculture', 'Professional services'], $b),
        'direction' => ['in' => 'Inbound', 'out' => 'Outbound'],
        'screening_status' => ['pending' => 'Pending', 'clear' => 'Clear', 'hit' => 'Hit', 'flagged' => 'Flagged'],
        'currency' => ['GBP' => 'GBP', 'USD' => 'USD', 'EUR' => 'EUR', 'NGN' => 'NGN'],
        'aml_case_type' => ['transaction' => 'Transaction', 'sanctions' => 'Sanctions', 'kyc' => 'KYC', 'edd' => 'EDD'],
        'aml_case_status' => ['new' => 'New', 'under_review' => 'Under review', 'escalated' => 'Escalated', 'sar_decided' => 'SAR decided', 'sar_submitted' => 'SAR submitted', 'closed' => 'Closed'],

        'incident_type' => ['operational' => 'Operational', 'data' => 'Data', 'financial_crime' => 'Financial crime', 'cyber' => 'Cyber', 'regulatory' => 'Regulatory', 'conduct' => 'Conduct'],
        'incident_status' => ['open' => 'Open', 'investigating' => 'Investigating', 'remediating' => 'Remediating', 'closed' => 'Closed'],
        'rca_method' => ['5_whys' => '5 Whys', 'ishikawa' => 'Ishikawa (fishbone)', 'fault_tree' => 'Fault tree'],
        'action_source' => ['incident' => 'Incident', 'finding' => 'Audit finding', 'risk' => 'Risk', 'alert' => 'Alert'],
        'action_status' => ['open' => 'Open', 'in_progress' => 'In progress', 'done' => 'Done'],

        'supplier_tier' => ['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],
        'dd_status' => ['pending' => 'Pending', 'in_progress' => 'In progress', 'complete' => 'Complete'],
        'supplier_status' => ['onboarding' => 'Onboarding', 'active' => 'Active', 'suspended' => 'Suspended', 'exited' => 'Exited', 'offboarded' => 'Offboarded'],

        'vetting_status' => ['not_started' => 'Not started', 'pending' => 'Pending', 'in_progress' => 'In progress', 'cleared' => 'Cleared', 'failed' => 'Failed'],
        'vetting_check' => ['identity' => 'Identity', 'right_to_work' => 'Right to work', 'criminal_record' => 'Criminal record', 'credit' => 'Credit', 'references' => 'References', 'regulatory_reference' => 'Regulatory reference', 'education' => 'Education'],
        'access_decision' => ['retain' => 'Retain', 'revoke' => 'Revoke'],
        'system' => array_combine($s = ['Core Banking', 'Payments Hub', 'Active Directory', 'AWS Console', 'Salesforce CRM', 'Workday', 'SWIFT Alliance', 'Data Warehouse'], $s),

        'esg_framework' => array_combine($e = ['TCFD', 'CSRD', 'GRI', 'SASB', 'ISSB'], $e),
        'esg_pillar' => ['E' => 'Environmental', 'S' => 'Social', 'G' => 'Governance'],
        'esg_status' => ['on_track' => 'On track', 'at_risk' => 'At risk', 'off_track' => 'Off track', 'no_data' => 'No data'],

        'phase_status' => ['not_started' => 'Not started', 'in_progress' => 'In progress', 'complete' => 'Complete'],
        'integration_status' => ['connected' => 'Connected', 'degraded' => 'Degraded', 'simulated' => 'Simulated', 'disconnected' => 'Disconnected'],
        'integration_category' => array_combine($i = ['CRM', 'Core banking', 'HR', 'Identity', 'Case management', 'Screening', 'Ticketing', 'Data warehouse'], $i),

        'jurisdiction' => ['UK' => 'United Kingdom', 'NG' => 'Nigeria', 'EU' => 'European Union', 'US' => 'United States'],
        'country' => ['GB' => 'United Kingdom', 'NG' => 'Nigeria', 'IE' => 'Ireland', 'DE' => 'Germany', 'US' => 'United States', 'AE' => 'United Arab Emirates', 'CY' => 'Cyprus', 'IN' => 'India', 'ZA' => 'South Africa', 'VG' => 'British Virgin Islands', 'PA' => 'Panama', 'KY' => 'Cayman Islands', 'RU' => 'Russia'],
    ],

    /*
    | Countries treated as high / medium risk for AML scoring (from the web app).
    */
    'high_risk_countries' => ['VG', 'PA', 'KY', 'IR', 'KP', 'MM', 'SY', 'RU', 'BY'],
    'medium_risk_countries' => ['AE', 'NG', 'CY', 'TR', 'ZA', 'IN', 'MT'],

    /*
    |--------------------------------------------------------------------------
    | Badge tones: maps any status value to a visual tone
    |--------------------------------------------------------------------------
    | Tones: success, pending (amber), failed (red), info (blue), neutral (grey)
    */
    'tones' => [
        'success' => ['compliant', 'effective', 'complete', 'approved', 'active', 'verified', 'clear', 'on_track', 'pass', 'cleared', 'done', 'submitted', 'green', 'connected', 'satisfactory', 'closed', 'low', 'retain', 'standard', 'prepared'],
        'pending' => ['pending', 'partial', 'partially_effective', 'in_review', 'in_progress', 'investigating', 'acknowledged', 'amber', 'at_risk', 'warn', 'onboarding', 'under_review', 'fieldwork', 'reporting', 'remediating', 'upcoming', 'medium', 'moderate', 'pending_closure', 'needs_improvement', 'enhanced', 'degraded', 'required', 'sar_decided', 'monitoring'],
        'failed' => ['critical', 'high', 'non_compliant', 'ineffective', 'failed', 'fail', 'red', 'off_track', 'escalated', 'potential_match', 'confirmed_match', 'overdue', 'disconnected', 'revoke', 'unsatisfactory', 'suspended', 'expired', 'rejected', 'flagged'],
        'info' => ['open', 'new', 'planned', 'sar_submitted', 'in', 'out'],
        'neutral' => ['draft', 'not_tested', 'not_assessed', 'not_required', 'retired', 'not_started', 'no_data', 'offboarded', 'accept', 'mitigate', 'transfer', 'avoid'],
    ],
];
