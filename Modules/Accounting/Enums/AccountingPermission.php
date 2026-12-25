<?php

namespace Modules\Accounting\Enums;

/** 9 quyền của phân hệ. Ma trận vai trò - quyền nằm ở UnitRole::permissions(). */
enum AccountingPermission: string
{
    case View = 'accounting.view';
    case CreateEntries = 'accounting.entries.create';
    case ApproveEntries = 'accounting.entries.approve';
    case CreatePayments = 'accounting.payments.create';
    case ApprovePayments = 'accounting.payments.approve';
    case ReconcileBank = 'accounting.bank.reconcile';
    case ManagePeriods = 'accounting.periods.manage';
    case RequestAi = 'accounting.ai.request';
    case ViewAudit = 'accounting.audit.view';
}