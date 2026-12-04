<?php

/*
|--------------------------------------------------------------------------
| OysterChecks business rules used by the public API
|--------------------------------------------------------------------------
|
| These mirror the behaviour of the OysterChecks web app exactly, so the
| frontend sees the same routing, deadlines and labels it was built against.
|
*/

return [

    /*
    | Escalation steps. "role" routes to every active user with that role;
    | "dynamic" resolves from the alert (owner / BU manager). Unresolvable
    | steps fall back to the CRO.
    */
    'escalation_steps' => [
        'CONTROL_OWNER' => ['label' => 'Control owner', 'dynamic' => 'owner'],
        'BU_MANAGER' => ['label' => '1st line manager', 'role' => 'BU_MANAGER', 'dynamic' => 'bu_manager'],
        'COMPLIANCE' => ['label' => 'Compliance', 'role' => 'COMPLIANCE_OFFICER'],
        'MLRO' => ['label' => 'MLRO', 'role' => 'MLRO'],
        'CCO' => ['label' => 'CCO', 'role' => 'CCO'],
        'CRO' => ['label' => 'CRO', 'role' => 'CRO'],
        'LEGAL' => ['label' => 'Legal'],
        'HR' => ['label' => 'HR', 'role' => 'HR'],
        'CISO' => ['label' => 'CISO', 'role' => 'CISO'],
        'CTO' => ['label' => 'CTO'],
        'HEAD_OF_AUDIT' => ['label' => 'Head of Audit', 'role' => 'AUDIT'],
        'BOARD_AUDIT_COMMITTEE' => ['label' => 'Board Audit Committee', 'role' => 'BOARD'],
        'STEERING_COMMITTEE' => ['label' => 'Steering Committee', 'role' => 'BOARD'],
    ],

    /* Minutes allowed to acknowledge a new alert, by severity. */
    'ack_minutes' => ['critical' => 30, 'high' => 120, 'medium' => 480, 'low' => 1440],

    /* Statuses that count as "open" for alerts. */
    'open_alert_statuses' => ['open', 'acknowledged', 'investigating', 'escalated', 'pending_closure'],

    /* Regulator notification rule per incident type. */
    'incident_notification' => [
        'data' => ['regulator' => 'ICO', 'hours' => 72, 'basis' => 'UK GDPR Art. 33: personal data breach within 72 hours of awareness'],
        'operational' => ['regulator' => 'FCA', 'hours' => 24, 'basis' => 'FCA PRIN 11 / SUP 15.3: material operational incident, prompt notification'],
        'cyber' => ['regulator' => 'FCA', 'hours' => 24, 'basis' => 'FCA SUP 15.3: material cyber incident, prompt notification'],
        'regulatory' => ['regulator' => 'FCA', 'hours' => 72, 'basis' => 'FCA SUP 15.3: significant breach of rules'],
        'financial_crime' => ['regulator' => 'NCA', 'hours' => 168, 'basis' => 'Handled through the SAR workflow; record decision here'],
        'audit_finding' => ['regulator' => 'FCA', 'hours' => 72, 'basis' => 'Only where the finding is itself a reportable breach'],
    ],

    /* Months between supplier reviews, by tier. */
    'supplier_review_months' => ['critical' => 12, 'high' => 18, 'medium' => 24, 'low' => 36],

    /* Control effectiveness weight used for residual risk (max reduction 80%). */
    'control_reduction' => ['effective' => 0.6, 'partially_effective' => 0.3, 'ineffective' => 0, 'not_tested' => 0],
    'max_control_reduction' => 0.8,

    /* Permission needed to attach evidence to each entity type. */
    'evidence_permissions' => [
        'alert' => 'alerts:act', 'aml_case' => 'aml:write', 'incident' => 'incidents:write', 'audit_finding' => 'audit:read',
        'obligation' => 'compliance:write', 'control' => 'controls:write', 'csa' => 'csa:submit', 'esg_metric' => 'esg:write',
        'policy' => 'governance:write', 'supplier' => 'tprm:write',
    ],
    'evidence_max_kb' => 15360,

    /* Registers downloadable as CSV via /api/export/{register}. */
    'export_permissions' => [
        'alerts' => 'alerts:read', 'ccm' => 'ccm:read', 'obligations' => 'compliance:read', 'controls' => 'controls:read',
        'incidents' => 'incidents:read', 'risks' => 'risk:read', 'suppliers' => 'tprm:read',
    ],

    /* CCM evaluator catalogue: parameters each evaluator accepts. */
    'ccm_catalogue' => array (
  'unverified_onboarding' => 
  array (
    'label' => 'Unverified onboarding (KYC age)',
    'params' => 
    array (
      'hours' => 
      array (
        'label' => 'Hours without verified KYC',
        'min' => 1,
        'max' => 720,
      ),
    ),
  ),
  'unscreened_high_value' => 
  array (
    'label' => 'Unscreened high-value transaction',
    'params' => 
    array (
      'threshold' => 
      array (
        'label' => 'Threshold (£)',
        'min' => 100,
        'max' => 10000000,
      ),
      'graceMinutes' => 
      array (
        'label' => 'Screening grace (minutes)',
        'min' => 0,
        'max' => 240,
      ),
    ),
  ),
  'sar_overdue' => 
  array (
    'label' => 'SAR not submitted after decision',
    'params' => 
    array (
      'days' => 
      array (
        'label' => 'Days after decision',
        'min' => 1,
        'max' => 30,
      ),
      'warnDays' => 
      array (
        'label' => 'Warn after (days)',
        'min' => 0,
        'max' => 30,
      ),
    ),
  ),
  'edd_incomplete' => 
  array (
    'label' => 'EDD incomplete for high-risk customer',
    'params' => 
    array (
      'days' => 
      array (
        'label' => 'Days allowed',
        'min' => 1,
        'max' => 90,
      ),
    ),
  ),
  'kyc_expired' => 
  array (
    'label' => 'KYC refresh overdue (risk-based)',
    'params' => 
    array (
      'standardMonths' => 
      array (
        'label' => 'Standard (months)',
        'min' => 1,
        'max' => 60,
      ),
      'enhancedMonths' => 
      array (
        'label' => 'Enhanced (months)',
        'min' => 1,
        'max' => 36,
      ),
      'highMonths' => 
      array (
        'label' => 'High (months)',
        'min' => 1,
        'max' => 24,
      ),
      'warnDays' => 
      array (
        'label' => 'Warn window (days)',
        'min' => 0,
        'max' => 90,
      ),
    ),
  ),
  'new_starter_vetting' => 
  array (
    'label' => 'New starter without vetting clearance',
    'params' => 
    array (
      'days' => 
      array (
        'label' => 'Days before start',
        'min' => 0,
        'max' => 30,
      ),
      'warnDays' => 
      array (
        'label' => 'Warn window (days)',
        'min' => 0,
        'max' => 60,
      ),
    ),
  ),
  'privileged_access_review' => 
  array (
    'label' => 'Privileged access review age',
    'params' => 
    array (
      'days' => 
      array (
        'label' => 'Max days since review',
        'min' => 7,
        'max' => 365,
      ),
      'warnDays' => 
      array (
        'label' => 'Warn window (days)',
        'min' => 0,
        'max' => 60,
      ),
    ),
  ),
  'reg_report_deadline' => 
  array (
    'label' => 'Regulatory report deadline',
    'params' => 
    array (
      'days' => 
      array (
        'label' => 'Days before due',
        'min' => 0,
        'max' => 30,
      ),
      'warnDays' => 
      array (
        'label' => 'Warn window (days)',
        'min' => 0,
        'max' => 60,
      ),
    ),
  ),
  'csa_overdue' => 
  array (
    'label' => 'Control self-assessment overdue',
    'params' => 
    array (
      'warnDays' => 
      array (
        'label' => 'Warn window (days)',
        'min' => 0,
        'max' => 30,
      ),
    ),
  ),
  'audit_rec_overdue' => 
  array (
    'label' => 'Audit recommendation overdue',
    'params' => 
    array (
      'warnDays' => 
      array (
        'label' => 'Warn window (days)',
        'min' => 0,
        'max' => 60,
      ),
    ),
  ),
  'anomalous_volume' => 
  array (
    'label' => 'Anomalous transaction volume',
    'params' => 
    array (
      'sigma' => 
      array (
        'label' => 'Standard deviations',
        'min' => 1,
        'max' => 10,
      ),
      'baselineDays' => 
      array (
        'label' => 'Baseline (days)',
        'min' => 14,
        'max' => 365,
      ),
      'minBaselineDays' => 
      array (
        'label' => 'Min active baseline days',
        'min' => 1,
        'max' => 90,
      ),
    ),
  ),
  'control_double_fail' => 
  array (
    'label' => 'Consecutive control test failures',
    'params' => 
    array (
      'days' => 
      array (
        'label' => 'Window (days)',
        'min' => 1,
        'max' => 90,
      ),
    ),
  ),
),
];
