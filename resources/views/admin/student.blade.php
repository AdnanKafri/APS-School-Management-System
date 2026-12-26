@extends('admin.layouts.v2')

@section('page_title', 'الطلاب')
@section('page_subtitle', 'إدارة سجلات الطلاب')

@section('style')
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.3.2/css/buttons.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.1/css/jquery.dataTables.min.css">

<style>
    .student-index-v2 {
        direction: rtl;
        text-align: right;
    }

    .student-index-v2 #table_xx tbody td:last-child { white-space: nowrap; vertical-align: middle; }
    .student-index-v2 #table_xx tbody td:last-child > a,
    .student-index-v2 #table_xx tbody td:last-child > .dropdown { display: inline-flex; align-items: center; justify-content: center; vertical-align: middle; margin-inline: 3px; }
    .student-index-v2 #table_xx tbody td:last-child > a { min-width: 30px; min-height: 30px; }

    .student-index-v2 .student-field-counter {
        display: block;
        margin-top: 4px;
        color: #7a7484;
        font-size: 12px;
    }

    .student-index-v2 .student-create-errors {
        margin: 12px 20px 0;
    }

    .student-index-v2 .student-panel__filters select { min-height: 42px; border: 1px solid #adb5bd; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
    .student-index-v2 .student-panel__filters select:focus { border-color: #5e72e4; box-shadow: 0 0 0 3px rgba(94,114,228,.16); outline: 0; }
    .student-index-v2 .bulk-transfer-selection { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 0 0 14px; padding: 10px 12px; border: 1px solid rgba(91, 75, 138, 0.16); border-radius: 12px; background: rgba(91, 75, 138, 0.04); }
    .student-index-v2 .bulk-transfer-selection label { margin: 0; font-size: 14px; font-weight: 700; }
    .student-index-v2 #bulk-transfer-count { color: #5B4B8A; font-size: 14px; font-weight: 700; }
    .student-index-v2 .bulk-transfer-selection input[type="checkbox"],
    .student-index-v2 .bulk-transfer-student { width: 18px; height: 18px; vertical-align: middle; }

    #studentAccountExportModal .modal-dialog { width: calc(100% - 24px); max-width: 520px; margin: 1.75rem auto; }
    #studentAccountExportModal .modal-content { border: 0; border-radius: 16px; overflow: hidden; box-shadow: 0 18px 48px rgba(36, 31, 63, .2); }
    #studentAccountExportModal .modal-header { align-items: center; padding: 18px 22px; border-bottom: 1px solid #eceaf2; }
    #studentAccountExportModal .modal-title { color: #2d2940; font-size: 19px; font-weight: 800; }
    #studentAccountExportModal .close { margin: -6px auto -6px -8px; padding: 8px; }
    #studentAccountExportModal .modal-body { padding: 22px; }
    #studentAccountExportModal .form-group { margin-bottom: 18px; text-align: right; }
    #studentAccountExportModal .form-group:last-child { margin-bottom: 0; }
    #studentAccountExportModal label { display: block; margin-bottom: 8px; color: #464057; font-size: 14px; font-weight: 700; }
    #studentAccountExportModal .form-control { width: 100%; min-height: 46px; padding: 8px 12px; border: 1px solid #cbc7d8; border-radius: 10px; background: #fff; color: #302b40; font-size: 15px; line-height: 1.5; box-shadow: none; }
    #studentAccountExportModal .form-control:focus { border-color: #6f5aa8; box-shadow: 0 0 0 3px rgba(111, 90, 168, .14); }
    #studentAccountExportModal .form-control:disabled { background: #f5f4f8; color: #777184; cursor: not-allowed; }
    #studentAccountExportModal .form-text { min-height: 20px; margin-top: 7px; font-size: 13px; }
    #studentAccountExportModal .modal-footer { justify-content: flex-start; gap: 10px; padding: 15px 22px 20px; border-top: 1px solid #eceaf2; }
    #studentAccountExportModal .modal-footer .btn { min-width: 112px; min-height: 42px; margin: 0; border-radius: 9px; font-size: 14px; font-weight: 700; }

    @media (max-width: 575.98px) {
        #studentAccountExportModal .modal-dialog { width: calc(100% - 20px); margin: 10px auto; }
        #studentAccountExportModal .modal-header,
        #studentAccountExportModal .modal-body { padding: 16px; }
        #studentAccountExportModal .modal-footer { padding: 14px 16px 16px; }
        #studentAccountExportModal .modal-footer .btn { flex: 1 1 0; min-width: 0; }
    }

    html[dir="ltr"] .student-index-v2 {
        direction: ltr;
        text-align: left;
    }

    .student-index-v2 .btn,
    .student-index-v2 .btn:hover,
    .student-index-v2 .btn:focus {
        color: white !important;
    }

    .student-index-v2 .form-group {
        text-align: right;
    }

    .student-index-v2 label {
        font-size: 20px;
        color: black;
    }

    .student-index-v2 input {
        font-size: 17px !important;
    }

    .student-index-v2 th {
        font-size: 20px;
    }

    .student-index-v2 td {
        font-size: 17px;
    }

    .student-index-v2 a.page-link {
        color: #7571f9 !important;
    }

    .student-index-v2 .pagination {
        justify-content: center;
    }

    .student-index-v2 .dropdown-item {
        color: black !important;
        width: auto !important;
    }

    .student-index-v2 .fa-folder {
        margin: 2px;
    }

    .student-index-v2 .dorat {
        color: blue !important;
    }

    .student-index-v2 img {
        border-radius: 50%;
    }

    /* ///////////////////////////////////// */


    .student-index-v2 .wrapper {
        display: inline-flex;
        background: #fff;
        height: 100px;
        width: 400px;
        align-items: center;
        justify-content: space-evenly;
        border-radius: 5px;
        padding: 20px 15px;
        margin-left: 25px;
        box-shadow: 5px 5px 30px rgba(0, 0, 0, 0.2);
    }

    .student-index-v2 .wrapper .option {
        background: #fff;
        height: 100%;
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-evenly;
        margin: 0 10px;
        border-radius: 5px;
        cursor: pointer;
        padding: 0 10px;
        border: 2px solid lightgrey;
        transition: all 0.3s ease;
    }

    .student-index-v2 .wrapper .option .dot {
        height: 20px;
        width: 20px;
        background: #d9d9d9;
        border-radius: 50%;
        position: relative;
    }

    .student-index-v2 .wrapper .option .dot::before {
        position: absolute;
        content: "";
        top: 4px;
        left: 4px;
        width: 12px;
        height: 12px;
        background: #0069d9;
        border-radius: 50%;
        opacity: 0;
        transform: scale(1.5);
        transition: all 0.3s ease;
    }

    .student-index-v2 .wrapper input[type="radio"] {
        display: none;
    }

    #option-1:checked:checked~.option-1,
    #option-2:checked:checked~.option-2 {
        border-color: #0069d9;
        background: #0069d9;
    }

    #option-1:checked:checked~.option-1 .dot,
    #option-2:checked:checked~.option-2 .dot {
        background: #fff;
    }

    #option-1:checked:checked~.option-1 .dot::before,
    #option-2:checked:checked~.option-2 .dot::before {
        opacity: 1;
        transform: scale(1);
    }

    .student-index-v2 .wrapper .option span {
        font-size: 20px;
        color: #808080;
    }

    #option-1:checked:checked~.option-1 span,
    #option-2:checked:checked~.option-2 span {
        color: #fff;
    }

    .student-index-v2 .wrapper_lang {
        display: inline-flex;
        background: #fff;
        height: 100px;
        width: 400px;
        align-items: center;
        justify-content: space-evenly;
        border-radius: 5px;
        padding: 20px 15px;
        margin-left: 25px;
        box-shadow: 5px 5px 30px rgba(0, 0, 0, 0.2);
    }

    .student-index-v2 .wrapper_lang .option {
        background: #fff;
        height: 100%;
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-evenly;
        margin: 0 10px;
        border-radius: 5px;
        cursor: pointer;
        padding: 0 10px;
        border: 2px solid lightgrey;
        transition: all 0.3s ease;
    }

    .student-index-v2 .wrapper_lang .option .dot {
        height: 20px;
        width: 20px;
        background: #d9d9d9;
        border-radius: 50%;
        position: relative;
    }

    .student-index-v2 .wrapper_lang .option .dot::before {
        position: absolute;
        content: "";
        top: 4px;
        left: 4px;
        width: 12px;
        height: 12px;
        background: #0069d9;
        border-radius: 50%;
        opacity: 0;
        transform: scale(1.5);
        transition: all 0.3s ease;
    }

    .student-index-v2 .wrapper_lang input[type="radio"] {
        display: none;
    }

    #option-lang1:checked:checked~.option-lang1,
    #option-lang2:checked:checked~.option-lang2 {
        border-color: #0069d9;
        background: #0069d9;
    }

    #option-lang1:checked:checked~.option-lang1 .dot,
    #option-lang2:checked:checked~.option-lang2 .dot {
        background: #fff;
    }

    #option-lang1:checked:checked~.option-lang1 .dot::before,
    #option-lang2:checked:checked~.option-lang2 .dot::before {
        opacity: 1;
        transform: scale(1);
    }

    .student-index-v2 .wrapper_lang .option span {
        font-size: 20px;
        color: #808080;
    }

    #option-lang1:checked:checked~.option-lang1 span,
    #option-lang2:checked:checked~.option-lang2 span {
        color: #fff;
    }

    .student-index-v2 th {
        font-size: 20px;
        border-bottom: 1px solid #008991 !important;
        text-align: center !important;
    }

    .student-index-v2 td {
        font-size: 17px;
        border-bottom: 1px solid #008991 !important;
        color: black;
        text-align: center;
    }
    .student-index-v2 .table .thead-light th {
    color: #495057;
    background-color: white;
    /* border-color: #dee2e6; */
}
</style>
<style>
    .v2-shell .v2-sidebar .v2-menu-title,
    .v2-shell .v2-sidebar .v2-menu-link,
    .v2-shell .v2-sidebar .v2-menu-link span,
    .v2-shell .v2-sidebar .v2-sub-link,
    .v2-shell .v2-sidebar .v2-sidebar-brand div,
    .v2-shell .v2-navbar .v2-navbar-brand-ar,
    .v2-shell .v2-navbar .v2-navbar-brand-en,
    .v2-shell .v2-navbar .v2-navbar-page span,
    .v2-shell .v2-navbar .v2-user-btn,
    .v2-shell .v2-navbar .v2-user-name,
    .v2-shell .v2-navbar .dropdown-item,
    .v2-shell .v2-navbar .v2-nav-icon-btn,
    .v2-shell .v2-navbar .v2-dropdown-item {
        color: inherit !important;
    }

    .v2-content-wrap > .v2-card .breadcrumbs__item,
    .v2-content-wrap > .v2-card .breadcrumbs__item.is-active {
        color: #2f2b3a !important;
    }

    .v2-content-wrap > .v2-card:first-of-type {
        margin-bottom: 1.5rem !important;
    }

    .v2-content-wrap > .v2-card:first-of-type > div {
        padding: 1rem 1.25rem !important;
        gap: 1rem;
        align-items: flex-start !important;
    }

    .v2-content-wrap > .v2-card:first-of-type h5 {
        margin-bottom: .35rem !important;
        font-size: 1.35rem;
    }

    .v2-content-wrap > .v2-card:first-of-type small {
        display: inline-block;
        max-width: 40rem;
        color: #7b768f !important;
        line-height: 1.7;
    }

    .v2-content-wrap > .v2-card:first-of-type .breadcrumbs {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-start;
        gap: .45rem;
    }

    .student-breadcrumbs {
        font-size: .9rem;
        align-items: center;
        gap: .35rem;
    }

    .student-breadcrumbs .breadcrumbs__item {
        font-weight: 700;
    }

    .student-breadcrumbs a.breadcrumbs__item {
        color: #8a869a !important;
    }

    .student-breadcrumbs .breadcrumbs__item.is-active {
        color: #2f2b3a !important;
    }

    .student-breadcrumbs__sep {
        color: #b2aec0;
        font-weight: 700;
    }

    .student-index-v2 {
        direction: rtl;
        text-align: right;
    }

    .v2-navbar #v2-sidebar-toggle {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
    }

    body .modal-backdrop {
        z-index: 2000 !important;
    }

    body .modal {
        z-index: 2010 !important;
    }

    body .modal-dialog {
        margin: 1.75rem auto;
    }

    .v2-main,
    .v2-content-wrap,
    .student-index-v2 {
        overflow: visible !important;
    }

    .student-index-v2 .student-panel {
        margin: 0;
        border-radius: 22px;
        border: 1px solid rgba(91, 75, 138, 0.12);
        box-shadow: 0 18px 40px rgba(36, 30, 62, 0.08);
        overflow: hidden;
    }

    .student-index-v2 .student-panel .card-body {
        padding: 1.5rem;
        text-align: right !important;
        background: linear-gradient(180deg, rgba(91, 75, 138, 0.04), rgba(91, 75, 138, 0));
    }

    .student-index-v2 .student-panel__toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: .75rem;
    }

    .student-index-v2 .student-panel__controls {
        display: flex;
        align-items: center;
        gap: 12px;
        flex: 1 1 720px;
        flex-wrap: wrap;
        min-width: 0;
        justify-content: flex-start;
    }

    .student-index-v2 .student-panel__filters {
        margin-bottom: 0;
        display: flex;
        align-items: center;
        gap: 12px;
        flex: 1 1 420px;
        flex-wrap: wrap;
        min-width: 0;
    }

    .student-index-v2 .student-panel__filters .form-control {
        flex: 0 1 190px;
    }

    .student-index-v2 .student-panel__actions {
        display: flex;
        align-items: center;
        gap: .75rem;
        flex: 0 0 auto;
        justify-content: flex-start;
    }

    .student-index-v2 .student-panel__search {
        flex: 1 1 260px;
        min-width: 200px;
        max-width: 340px;
    }

    .student-index-v2 .student-panel__search .dataTables_filter {
        margin: 0;
    }

    .student-index-v2 .student-panel__search .dataTables_filter label {
        display: block;
        margin: 0;
        font-size: 0;
    }

    .student-index-v2 .student-panel__search .dataTables_filter input {
        width: min(320px, 100%);
        min-height: 44px;
        margin: 0;
        border: 1px solid #adb5bd;
        border-radius: 10px;
        padding: .55rem .8rem;
        box-shadow: 0 1px 2px rgba(0,0,0,.06);
    }

    .student-index-v2 .student-panel__search .dataTables_filter input:focus {
        border-color: #5e72e4;
        box-shadow: 0 0 0 3px rgba(94,114,228,.16);
        outline: 0;
    }

    .student-index-v2 .student-panel__actions .btn {
        min-height: 44px;
        white-space: nowrap;
    }

    .student-index-v2 .btn {
        border-radius: 12px;
        font-weight: 700;
        padding: .72rem 1.15rem;
    }

    .student-index-v2 .btn-success,
    .student-index-v2 .btn-primary {
        background: #5B4B8A;
        border-color: #5B4B8A;
        color: #fff !important;
        box-shadow: 0 10px 22px rgba(91, 75, 138, 0.16);
    }

    .student-index-v2 .btn-success:hover,
    .student-index-v2 .btn-primary:hover {
        background: #4d3f77;
        border-color: #4d3f77;
    }

    .student-index-v2 .row {
        row-gap: .75rem;
    }

    .student-index-v2 .form-control {
        min-height: 44px;
        border-radius: 12px;
        border-color: rgba(91, 75, 138, 0.18);
        box-shadow: none;
    }

    .student-index-v2 .form-control:focus {
        border-color: #5B4B8A;
        box-shadow: 0 0 0 .2rem rgba(91, 75, 138, 0.14);
    }

    .student-index-v2 .table-responsive {
        margin-top: 1.25rem;
        overflow-x: auto !important;
        overflow-y: visible !important;
        border-radius: 18px;
        border: 1px solid rgba(91, 75, 138, 0.12);
        background: #fff;
    }

    .student-index-v2 .table {
        width: 100% !important;
        margin-bottom: 0;
    }

    .student-index-v2 .table .thead-light th {
        background: #f9f7fe;
        color: #2f2b3a;
        font-size: 1rem;
        font-weight: 800;
        border-bottom: 1px solid rgba(91, 75, 138, 0.14) !important;
        padding: 1rem .75rem !important;
    }

    .student-index-v2 .table td {
        font-size: 16px;
        color: #3f3a52;
        border-bottom: 1px solid rgba(91, 75, 138, 0.1) !important;
        vertical-align: middle;
        padding: 1rem .75rem !important;
    }

    .student-index-v2 .dataTables_wrapper {
        padding: .5rem 1rem .5rem;
    }

    .student-index-v2 .dataTables_wrapper .dataTables_length,
    .student-index-v2 .dataTables_wrapper .dataTables_filter,
    .student-index-v2 .dataTables_wrapper .dataTables_info,
    .student-index-v2 .dataTables_wrapper .dataTables_paginate {
        margin-bottom: .75rem;
    }

    .student-index-v2 .dataTables_wrapper .dataTables_paginate {
        padding-top: .5rem;
    }

    .student-index-v2 .dataTables_wrapper .dataTables_filter {
        display: none;
    }

    .student-index-v2 .table img {
        border-radius: 50%;
        object-fit: cover;
    }

    .student-index-v2 .dropdown-item {
        color: #2f2b3a !important;
        width: auto !important;
        border-radius: 10px;
        padding: .55rem .75rem;
    }

    .student-index-v2 .dropdown-item:hover {
        background: rgba(91, 75, 138, 0.08);
    }

    .student-index-v2 .dataTables_wrapper .dataTables_filter input {
        min-height: auto;
        border-radius: 10px;
        border: 1px solid rgba(91, 75, 138, 0.16);
        padding: .35rem .65rem;
    }

    .student-index-v2 .dataTables_wrapper .dataTables_length select {
        min-height: auto;
    }

    .student-index-v2 .modal-content {
        border: 0;
        border-radius: 18px;
        box-shadow: 0 24px 60px rgba(36, 30, 62, 0.16);
    }

    #user_name_modal #dvContainer .form-group { height: auto !important; overflow-wrap: anywhere; }
    #user_name_modal .modal-footer {
        direction: rtl;
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-start;
        gap: 8px;
    }
    #user_name_modal .modal-footer .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        margin: 0;
        padding: .65rem .85rem;
        min-height: 44px;
        border-radius: 12px;
        font-size: 14px;
        font-weight: 700;
        white-space: normal;
    }
    #user_name_modal [data-account-print] {
        color: #fff;
        background: #28466a;
        border-color: #28466a;
    }
    #user_name_modal [data-account-print]:hover { background: #193553; }
    #user_name_modal [data-account-feedback]:empty { display: none; }
    @media (max-width: 767px) {
        #user_name_modal .modal-footer .btn { flex: 1 1 40%; min-width: 0; }
        #user_name_modal .modal-footer button { flex-basis: 100%; }
    }
    .student-index-v2 .modal-header,
    .student-index-v2 .modal-footer {
        border-color: rgba(91, 75, 138, 0.12);
    }

    #v2-shell.student-sidebar-collapsed .v2-sidebar {
        width: 88px;
    }

    html[dir="ltr"] #v2-shell.student-sidebar-collapsed .v2-main {
        margin-left: 88px;
    }

    html[dir="rtl"] #v2-shell.student-sidebar-collapsed .v2-main {
        margin-right: 88px;
    }

    #v2-shell.student-sidebar-collapsed .v2-sidebar-brand {
        justify-content: center !important;
        padding-inline: .75rem;
    }

    #v2-shell.student-sidebar-collapsed .v2-sidebar-brand .d-flex.align-items-center > div:last-child,
    #v2-shell.student-sidebar-collapsed .v2-menu-title,
    #v2-shell.student-sidebar-collapsed .v2-menu-link span,
    #v2-shell.student-sidebar-collapsed .v2-submenu,
    #v2-shell.student-sidebar-collapsed .v2-menu-toggle .fa-chevron-down {
        display: none !important;
    }

    #v2-shell.student-sidebar-collapsed .v2-sidebar-menu {
        padding-inline: .4rem;
    }

    #v2-shell.student-sidebar-collapsed .v2-menu-link {
        justify-content: center;
        padding-inline: .5rem;
        min-height: 48px;
    }

    #v2-shell.student-sidebar-collapsed .v2-menu-link i:first-child {
        margin-inline: 0;
    }

    #v2-shell.student-sidebar-collapsed .v2-menu-link.active {
        border-inline-start: 0;
        box-shadow: inset 0 0 0 1px rgba(59,130,246,0.15);
    }

    @media (max-width: 991.98px) {
        .v2-content-wrap > .v2-card:first-of-type > div {
            padding: .95rem 1rem !important;
        }

        .student-index-v2 .student-panel .card-body {
            padding: 1rem;
        }

        .student-index-v2 .student-panel__toolbar {
            flex-direction: column;
            align-items: stretch;
        }

        .student-index-v2 .student-panel__controls,
        .student-index-v2 .student-panel__filters {
            flex: 1 1 auto;
            width: 100%;
        }

        .student-index-v2 .student-panel__actions {
            width: 100%;
            justify-content: stretch;
        }

        .student-index-v2 .student-panel__actions .btn {
            width: 100%;
        }

        .student-index-v2 .student-panel__search {
            width: 100%;
            max-width: none;
        }

        .student-index-v2 .student-panel__search .dataTables_filter input {
            width: 100%;
        }

        .student-index-v2 .student-panel__filters .form-control {
            flex: 1 1 100%;
        }

        .student-index-v2 .wrapper,
        .student-index-v2 .wrapper_lang {
            width: 100%;
            margin-left: 0;
        }
    }
</style>
<link href="{{ asset('assets/admin/plugins/toastr/css/toastr.min.css')  }}" rel="stylesheet">

@endsection

@section('breadcrumbs')

<nav class="breadcrumbs student-breadcrumbs" aria-label="Breadcrumb">
    <a href="{{ route('dashboard.index') }}" class="breadcrumbs__item">لوحة التحكم</a>
    <span class="student-breadcrumbs__sep" aria-hidden="true">/</span>
    <span class="breadcrumbs__item is-active">الطلاب</span>
</nav>

@endsection

@section('content')
<div class="student-index-v2">

@if (!$year2)
    <div class="alert alert-warning" role="alert">
        {{ __('student_transfer.validation.transfer_active_year_missing') }}
    </div>
@endif
@if (session('warning'))
    <div class="alert alert-warning" role="alert">{{ session('warning') }}</div>
@endif
@if (session('student_transfer_failures'))
    <div class="alert alert-warning" role="alert">
        <strong>{{ html_entity_decode(__('student_transfer.ui.failure_heading')) }}</strong>
        <ul class="mb-0 mt-2">
            @foreach (session('student_transfer_failures') as $failure)
                <li>{{ $failure['student_name'] }}: {{ $failure['reason'] }}</li>
            @endforeach
        </ul>
    </div>
@endif

<!------------------------------------------------>

@php
$about = \App\Other::find(1);
@endphp
  @php
        $school_data = \App\School_data::first();
        @endphp
{{-- <div class=" col-12 col-lg-2" style="text-align: left;">
    <a class="btn btn-success" >  <a href="{{ route('export_student1') }}"></a>تصدير الطلاب </a>
</div> --}}

<div id="student-delete-feedback" class="alert alert-success" role="status" aria-live="polite" hidden></div>
<div class="modal fade " id="delete_class">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="student-delete-form" action="{{ route('delete_student') }}" method="POST"
                data-session="{{ __('student_deletion.session') }}" data-forbidden="{{ __('student_deletion.forbidden') }}"
                data-invalid="{{ __('student_deletion.invalid') }}" data-failed="{{ __('student_deletion.failed') }}"
                data-network="{{ __('student_deletion.network') }}">
                @csrf
                <input type="hidden" name="student_delete_form" value="1">
                <input type="hidden" name="student_id" id="delete_class_id" value="{{ old('student_delete_form') ? old('student_id') : '' }}">
                <div class="modal-header" style="direction: rtl">
                    <h2 class="modal-title">حذف طالب</h2>
                    <button type="button" class="close" data-dismiss="modal" aria-hidden="true"
                        style="padding: 0px;margin: 0px;">&times;</button>
                </div>
                <div class="modal-body" style="font-size: 25px;text-align: center;color: black">
                    <h3 id="h4_text" style="direction: rtl; color: red;"></h3>
                    <div id="student-delete-errors" class="alert alert-danger" role="alert" aria-live="assertive" @unless(old('student_delete_form') && $errors->any()) hidden @endunless>
                        @if(old('student_delete_form')) @foreach($errors->all() as $message)<p class="mb-1">{{ $message }}</p>@endforeach @endif
                    </div>
                    <a href="{{ route('admin.students.lifecycle_archive') }}">أرشيف الطلاب</a>
                    <hr>
                    <h3>ادخل كلمة المرور للحذف</h3>
                    <input type="password" class="form-control" name="password" placeholder="كلمة المرور" required autocomplete="current-password" aria-label="كلمة مرور حسابك الإداري"
                        style="direction: rtl; border: 1px solid #ff053a;">
                </div>
                <div class="modal-footer">
                    <a class="btn btn-default" data-dismiss="modal">الغاء</a>
                    <button class="btn btn-primary" type="submit" id="student-delete-submit">حذف</button>
                </div>
            </form>
        </div>
    </div>
</div>


@can('Account_Information_student')
<div class="modal fade" id="user_name_modal" tabindex="-1" role="dialog" aria-label="بيانات حساب الطالب"
    style="display: none; padding-right: 17px;">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-body" id="dvContainer">
                <div class="row">
                    <div class="col-lg-4 col-12">
                        <img src="{{  asset('storage/'. $school_data->logo)}}" style="width: inherit;height: inherit; border-radius: 0%">
                    </div>
                    <div class="col-lg-8 col-12">
                        <div style="height: 5%"></div>
                        <div class="form-group" style="height: 30%">
                            <label for=""
                                style="font-size: 30px;font-weight: 600;text-align: center;display: block;color: #001586">اسم
                                الطالب </label>
                            <p style="color: black;font-size: 20px;display: block;text-align: center" id="name_share">
                            </p>
                        </div>
                        <div class="form-group" style="height: 30%">
                            <label for=""
                                style="font-size: 30px;font-weight: 600;text-align: center;display: block;color: #001586">اسم
                                المستخدم </label>
                            <p style="color: black;font-size: 20px;display: block;text-align: center"
                                id="username_share"></p>
                        </div>
                        <div class="form-group" style="height: 30%">
                            <label for=""
                                style="font-size: 30px;font-weight: 600;text-align: center;display: block;color: #001586">كلمة
                                المرور </label>
                            <p style="color: black;font-size: 20px;display: block;text-align: center" id="pass_share">
                            </p>
                        </div>
                        <div style="height: 5%"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a class="btn btn-info" data-dismiss="modal">اغلاق</a>
                <a class="btn btn-success" id="screenshot">تنزيل</a>
                <button type="button" class="btn btn-primary" data-account-copy><i class="fa fa-copy" aria-hidden="true"></i> نسخ رسالة بيانات الطالب</button>
                <button type="button" class="btn" data-account-print><svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M6 8V3h12v5M6 17H2V8h20v9h-4M6 14h12v7H6zM17 11h2"/></svg> طباعة بطاقة بيانات الطالب</button>
                <small class="w-100 text-right text-danger" role="status" data-account-feedback></small>
            </div>
        </div>
    </div>
</div>


@include('admin.partials.student_account_card')
@endcan

{{-- ////////// --}}

<div class="modal fade createStudentModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('student_store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="student_create_form" value="1">

                @if($errors->any() && old('student_create_form'))
                    <div class="alert alert-danger student-create-errors" role="alert">
                        <strong>{{ __('admin.students.validation.form_failed') }}</strong>
                        <ul class="mb-0 mt-2">
                            @foreach($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="modal-header">
                    <h4 class="modal-title">إنشاء طالب</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>الإسم الأول بالعربية</label>
                        <input type="text" name="first_name" class="form-control a @error('first_name') is-invalid @enderror" style="direction:rtl" value="{{ old('first_name') }}"
                            maxlength="80" placeholder="الإسم الأول" required>
                    </div>

                    <div class="form-group">
                        <label>الكنية بالعربية</label>
                        <input type="text" name="last_name" class="form-control b @error('last_name') is-invalid @enderror" value="{{ old('last_name') }}" maxlength="80"
                            style="direction:rtl" placeholder="الكنية" required>
                    </div>
                    <div class="form-group">
                        <label>الإسم الأول بالانكليزية</label>
                        <input type="text" name="first_name_en" class="form-control a english_name @error('first_name_en') is-invalid @enderror"
                            style="direction:rtl" value="{{ old('first_name_en') }}" maxlength="80" placeholder="الإسم الأول">
                    </div>

                    <div class="form-group">
                        <label> الكنية بالانكليزية</label>
                        <input type="text" name="last_name_en" class="form-control b english_name @error('last_name_en') is-invalid @enderror" value="{{ old('last_name_en') }}"
                            maxlength="80" style="direction:rtl" placeholder="الكنية">
                    </div>

                    <div class="form-group">
                        <label>اسم الأب </label>
                        <input type="text" name="father_name" class="form-control b @error('father_name') is-invalid @enderror" value="{{ old('father_name') }}" maxlength="80"
                            style="direction:rtl" placeholder="اسم الأب " required>
                    </div>

{{--
                    <div class="form-group">
                        <label>رقم الأب</label>
                        <input type="text" name="father_phone" class="form-control b" value="" maxlength="20"
                            style="direction:rtl" placeholder="رقم الأب ">
                    </div> --}}


                    <div class="form-group">
                        <label>اسم الأم</label>
                        <input type="text" name="mother_name" class="form-control b @error('mother_name') is-invalid @enderror" value="{{ old('mother_name') }}" maxlength="80"
                            style="direction:rtl" placeholder="اسم الأم">
                    </div>


                    {{-- <div class="form-group">
                        <label>رقم الأم</label>
                        <input type="text" name="mother_phone" class="form-control b" value="" maxlength="20"
                            style="direction:rtl" placeholder="رقم الأم ">
                    </div> --}}


                    {{-- <div class="form-group">
                        <label>مكان الولادة</label>
                        <input type="text" name="place_birth" class="form-control b"
                            value="" maxlength="400"style="direction:rtl"
                            placeholder="مكان الولادة">
                    </div> --}}



                    <div class="form-group">
                        <label>تاريخ الولادة</label>
                        <input type="date" name="date_birth" class="form-control b @error('date_birth') is-invalid @enderror" value="{{ old('date_birth') }}" style="direction:rtl"
                            placeholder="تاريخ الولادة">
                    </div>

                    <div class="form-group">
                        <label>الديانة</label>

                        <select name="religion" id="student-religion" class="form-control dep @error('religion') is-invalid @enderror"
                            style="min-height: 36px;direction: rtl">
                            <option value="0" {{ old('religion', '0') == '0' ? 'selected' : '' }}>مسلم</option>
                            <option value="1" {{ old('religion') == '1' ? 'selected' : '' }}>مسيحي</option>
                        </select>

                    </div>



                 <div class="form-group">
                        <label>العنوان الحالي</label>
                        <input type="text" name="address" class="form-control b @error('address') is-invalid @enderror" style="direction:rtl" value="{{ old('address') }}"
                            maxlength="400" placeholder="االعنوان الحالي">
                    </div> 

                    <div class="form-group">
                        <label>رقم الهاتف المعتمد</label>
                        <input type="text" name="phone" class="form-control b @error('phone') is-invalid @enderror" style="direction:rtl" value="{{ old('phone') }}"
                            maxlength="20" placeholder="رقم الهاتف المعتمد" required>
                    </div>
                          <div class="form-group">
                        <label>الدولة   </label>
                        

                        <select class="form-control ldir @error('country') is-invalid @enderror" for="country" id="country" placeholder="مكان الإقامة" name="country" required>
                            <option value="اختر البلد">اختر البلد</option>
                            <option value="سوريا">سوريا</option>
                            <option value="الامارات العربية المتحدة">الامارات العربية المتحدة</option>
                            <option value="المملكة العربية السعودية">المملكة العربية السعودية</option>
                            <option value="لبنان">لبنان</option>
                            <option value="الأردن">الأردن</option>
                            <option value="فنزويلا">فنزويلا</option>
                            <option value="تركيا">تركيا</option>
                            <option value="تونس">تونس</option>
                            <option value="الولايات المتحدة الأمريكية">الولايات المتحدة الأمريكية</option>
                            <option value="السويد">السويد</option>
                            <option value="ألمانيا">ألمانيا</option>
                            <option value="هولندا">هولندا</option>
                            <option value="العراق">العراق</option>
                            <option value="فلسطين">فلسطين</option>
                            <option value="آروبا">آروبا</option>
                            <option value="أذربيجان">أذربيجان</option>
                            <option value="أرمينيا">أرمينيا</option>
                            <option value="أسبانيا">أسبانيا</option>
                            <option value="أستراليا">أستراليا</option>
                            <option value="أفغانستان">أفغانستان</option>
                            <option value="ألبانيا">ألبانيا</option>
                            <option value="أنتيجوا وبربودا">أنتيجوا وبربودا</option>
                            <option value="أنجولا">أنجولا</option>
                            <option value="أنجويلا">أنجويلا</option>
                            <option value="أندورا">أندورا</option>
                            <option value="أورجواي">أورجواي</option>
                            <option value="أوزبكستان">أوزبكستان</option>
                            <option value="أوغندا">أوغندا</option>
                            <option value="أوكرانيا">أوكرانيا</option>
                            <option value="أيرلندا">أيرلندا</option>
                            <option value="أيسلندا">أيسلندا</option>
                            <option value="اثيوبيا">اثيوبيا</option>
                            <option value="اريتريا">اريتريا</option>
                            <option value="استونيا">استونيا</option>
                            <option value="الأرجنتين">الأرجنتين</option>
                            <option value="الاكوادور">الاكوادور</option>
                            <option value="الباهاما">الباهاما</option>
                            <option value="البحرين">البحرين</option>
                            <option value="البرازيل">البرازيل</option>
                            <option value="البرتغال">البرتغال</option>
                            <option value="البوسنة والهرسك">البوسنة والهرسك</option>
                            <option value="الجابون">الجابون</option>
                            <option value="الجبل الأسود">الجبل الأسود</option>
                            <option value="الجزائر">الجزائر</option>
                            <option value="الدانمرك">الدانمرك</option>
                            <option value="الرأس الأخضر">الرأس الأخضر</option>
                            <option value="السلفادور">السلفادور</option>
                            <option value="السنغال">السنغال</option>
                            <option value="السودان">السودان</option>
                            <option value="الصحراء الغربية">الصحراء الغربية</option>
                            <option value="الصومال">الصومال</option>
                            <option value="الصين">الصين</option>
                            <option value="الفاتيكان">الفاتيكان</option>
                            <option value="الفيلبين">الفيلبين</option>
                            <option value="القطب الجنوبي">القطب الجنوبي</option>
                            <option value="الكاميرون">الكاميرون</option>
                            <option value="الكونغو - برازافيل">الكونغو - برازافيل</option>
                            <option value="الكويت">الكويت</option>
                            <option value="المجر">المجر</option>
                            <option value="المحيط الهندي البريطاني">المحيط الهندي البريطاني</option>
                            <option value="المغرب">المغرب</option>
                            <option value="المقاطعات الجنوبية الفرنسية">المقاطعات الجنوبية الفرنسية</option>
                            <option value="المكسيك">المكسيك</option>
                            <option value="المملكة المتحدة">المملكة المتحدة</option>
                            <option value="النرويج">النرويج</option>
                            <option value="النمسا">النمسا</option>
                            <option value="النيجر">النيجر</option>
                            <option value="الهند">الهند</option>
                            <option value="اليابان">اليابان</option>
                            <option value="اليمن">اليمن</option>
                            <option value="اليونان">اليونان</option>
                            <option value="اندونيسيا">اندونيسيا</option>
                            <option value="ايران">ايران</option>
                            <option value="ايطاليا">ايطاليا</option>
                            <option value="بابوا غينيا الجديدة">بابوا غينيا الجديدة</option>
                            <option value="باراجواي">باراجواي</option>
                            <option value="باكستان">باكستان</option>
                            <option value="بالاو">بالاو</option>
                            <option value="بتسوانا">بتسوانا</option>
                            <option value="بتكايرن">بتكايرن</option>
                            <option value="بربادوس">بربادوس</option>
                            <option value="برمودا">برمودا</option>
                            <option value="بروناي">بروناي</option>
                            <option value="بلجيكا">بلجيكا</option>
                            <option value="بلغاريا">بلغاريا</option>
                            <option value="بليز">بليز</option>
                            <option value="بنجلاديش">بنجلاديش</option>
                            <option value="بنما">بنما</option>
                            <option value="بنين">بنين</option>
                            <option value="بوتان">بوتان</option>
                            <option value="بورتوريكو">بورتوريكو</option>
                            <option value="بوركينا فاسو">بوركينا فاسو</option>
                            <option value="بوروندي">بوروندي</option>
                            <option value="بولندا">بولندا</option>
                            <option value="بوليفيا">بوليفيا</option>
                            <option value="بولينيزيا الفرنسية">بولينيزيا الفرنسية</option>
                            <option value="بيرو">بيرو</option>
                            <option value="تانزانيا">تانزانيا</option>
                            <option value="تايلند">تايلند</option>
                            <option value="تايوان">تايوان</option>
                            <option value="تركمانستان">تركمانستان</option>
                            <option value="ترينيداد وتوباغو">ترينيداد وتوباغو</option>
                            <option value="تشاد">تشاد</option>
                            <option value="توجو">توجو</option>
                            <option value="توفالو">توفالو</option>
                            <option value="توكيلو">توكيلو</option>
                            <option value="تونجا">تونجا</option>
                            <option value="تيمور الشرقية">تيمور الشرقية</option>
                            <option value="جامايكا">جامايكا</option>
                            <option value="جبل طارق">جبل طارق</option>
                            <option value="جرينادا">جرينادا</option>
                            <option value="جرينلاند">جرينلاند</option>
                            <option value="جزر أولان">جزر أولان</option>
                            <option value="جزر الأنتيل الهولندية">جزر الأنتيل الهولندية</option>
                            <option value="جزر الترك وجايكوس">جزر الترك وجايكوس</option>
                            <option value="جزر القمر">جزر القمر</option>
                            <option value="جزر الكايمن">جزر الكايمن</option>
                            <option value="جزر المارشال">جزر المارشال</option>
                            <option value="جزر الملديف">جزر الملديف</option>
                            <option value="جزر الولايات المتحدة البعيدة الصغيرة">جزر الولايات المتحدة البعيدة الصغيرة</option>
                            <option value="جزر سليمان">جزر سليمان</option>
                            <option value="جزر فارو">جزر فارو</option>
                            <option value="جزر فارو">جزر فارو</option>
                            <option value="جزر كوك">جزر كوك</option>
                            <option value="جزر كريسماس">جزر كريسماس</option>
                            <option value="جزر نافيبي">جزر نافيبي</option>
                            <option value="جزر هاواي">جزر هاواي</option>
                            <option value="جواتيمالا">جواتيمالا</option>
                            <option value="جيبوتي">جيبوتي</option>
                            <option value="جمهورية الكونغو الديمقراطية">جمهورية الكونغو الديمقراطية</option>
                            <option value="جزر المالديف">جزر المالديف</option>
                            <option value="جيبوتي">جيبوتي</option>
                            <option value="جمهورية التشيك">جمهورية التشيك</option>
                            <option value="جنوب السودان">جنوب السودان</option>
                            <option value="جنوب أفريقيا">جنوب أفريقيا</option>
                            <option value="غابون">غابون</option>
                            <option value="غامبيا">غامبيا</option>
                            <option value="غينيا">غينيا</option>
                            <option value="غينيا بيساو">غينيا بيساو</option>
                            <option value="فانواتو">فانواتو</option>
                            <option value="فرنسا">فرنسا</option>
                            <option value="فلسطين">فلسطين</option>
                            <option value="فيتنام">فيتنام</option>
                            <option value="فنلندا">فنلندا</option>
                            <option value="فنزويلا">فنزويلا</option>
                            <option value="كابو فيردي">كابو فيردي</option>
                            <option value="كازاخستان">كازاخستان</option>
                            <option value="كاليدونيا الجديدة">كاليدونيا الجديدة</option>
                            <option value="كامبوديا">كامبوديا</option>
                            <option value="كانادا">كانادا</option>
                            <option value="كرواتيا">كرواتيا</option>
                            <option value="كوبا">كوبا</option>
                            <option value="كولومبيا">كولومبيا</option>
                            <option value="كويت">الكويت</option>
                            <option value="كيريباتي">كيريباتي</option>
                            <option value="كولومبيا">كولومبيا</option>
                            <option value="كوسوفو">كوسوفو</option>
                            <option value="كوت ديفوار">كوت ديفوار</option>
                            <option value="لاتفيا">لاتفيا</option>
                            <option value="لبنان">لبنان</option>
                            <option value="ليبيا">ليبيا</option>
                            <option value="ليتوانيا">ليتوانيا</option>
                            <option value="مالاوي">مالاوي</option>
                            <option value="ماليزيا">ماليزيا</option>
                            <option value="مالي">مالي</option>
                            <option value="ماروكو">ماروكو</option>
                            <option value="مارتينيك">مارتينيك</option>
                            <option value="ماكاو">ماكاو</option>
                            <option value="مدغشقر">مدغشقر</option>
                            <option value="مصر">مصر</option>
                            <option value="موزمبيق">موزمبيق</option>
                            <option value="مولدوفا">مولدوفا</option>
                            <option value="مونتينيغرو">مونتينيغرو</option>
                            <option value="موريشيوس">موريشيوس</option>
                            <option value="موريتانيا">موريتانيا</option>
                            <option value="موريشيوس">موريشيوس</option>
                            <option value="مملكة البحرين">مملكة البحرين</option>
                            <option value="مملكة هولندا">مملكة هولندا</option>
                            <option value="منغوليا">منغوليا</option>
                            <option value="موزمبيق">موزمبيق</option>
                            <option value="مقدونيا">مقدونيا</option>
                            <option value="مالي">مالي</option>
                            <option value="ميانمار">ميانمار</option>
                            <option value="ناميبيا">ناميبيا</option>
                            <option value="نيوزيلندا">نيوزيلندا</option>
                            <option value="نيجر">نيجر</option>
                            <option value="نيجيريا">نيجيريا</option>
                            <option value="هندوراس">هندوراس</option>
                            <option value="هايتي">هايتي</option>
                            <option value="هونج كونج الصينية">هونج كونج الصينية</option>
                            <option value="يابان">يابان</option>
                        </select>
                        

                    </div>



                    {{-- <div class="form-group" style="text-align: center">
                        <label>من داخل سوريا</label>
                        <input type="radio" name="place" class="form-control place"
                            value="inside"
                            placeholder="من داخل سوريا" required>

                            <label>من خارج سوريا</label>

                            <input type="radio" name="place" class="form-control place"
                            value="outside"
                            placeholder="من خارج سوريا" required>
                    </div> --}}


                    {{-- <hr>


                    <div class="form-group" style="text-align: center">
                        <label>صف أول ابتدائي</label>
                        <input type="radio" name="status" class="form-control status"
                            value="new"
                            placeholder="Type phone" required>

                            <label>غير ذلك (طالب منقول من مدرسة أخرى)</label>

                            <input type="radio" name="status" class="form-control status"
                            value="transported"
                            placeholder="Type phone" required>
                    </div> --}}


                    {{--
                    <div id="mydiv1">

                    </div> --}}
                    {{--
                    <div class="form-group">
                        <label>الصورة الشخصية </label>

                        <div class="custom-file">
                            <input type="file" name="image" class="form-control" id="customFileLang"  >
                        </div>
                    </div> --}}




                    <div class="form-group">
                        <label>الصف</label>

                        @error('class_id')<small class="text-danger d-block">{{ $message }}</small>@enderror
                        <select name="class_id" id="classes" class="form-control dep @error('class_id') is-invalid @enderror"
                            style="min-height: 36px;direction: rtl" required>
                            <option value="">اختر الصف الدراسي</option>
                            @foreach ($classes as $class)
                            <option value="{{ $class->id }}" {{ old('class_id') == $class->id ? 'selected' : '' }}>{{ $class->name }}</option>
                            @endforeach

                        </select>

                    </div>

                    <div class="form-group" id="">
                        <label>الشعبة</label>

                        @error('room_id')<small class="text-danger d-block">{{ $message }}</small>@enderror
                        <select name="room_id" id="class_room" class="form-control dep @error('room_id') is-invalid @enderror" data-old-room-id="{{ old('room_id') }}"
                            style="min-height: 36px;direction: rtl" required>
                            <option value="">اختر الشعبة الدراسية</option>
                        </select>

                    </div>
                    <div class="form-group">
                        <label>رقم السجل العام </label>
                        @error('public_record_number')<small class="text-danger d-block">{{ $message }}</small>@enderror
                        <small class="form-text text-muted">{{ __('admin.students.validation.public_record_number_format') }}</small>
                        <input type="text" name="public_record_number" class="form-control public_record_number @error('public_record_number') is-invalid @enderror" style="direction:rtl"
                            value="{{ old('public_record_number') }}" maxlength="15" pattern="[0-9]+(?:-[0-9]+)*"
                            placeholder="رقم السجل  العام" required>
                    </div>

                </div>
                <div class="modal-footer">
                    <a class="btn btn-default" data-dismiss="modal">الغاء</a>
                    <button class="btn btn-info" id="save" type="submit">حفظ</button>
                </div>
            </form>
        </div>
    </div>
</div>


<div class="modal fade changeStudentModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('student_change') }}" enctype="multipart/form-data">
                @csrf

                <div class="modal-header">
                    <h5 class="modal-title"> &nbsp; <span class="student_name"
                            style="font-weight: bold; font-size: 20px"></span>
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                </div>
                <div class="modal-body">



                    <input type="hidden" name="student_id" id="student_id">
                    <input type="hidden" name="old_class_id" id="old_class_id2">

                    <input type="hidden" name="year_id" id="years" value="{{ $year2 ? $year2->id : '' }}">

                    @include('admin.students._transfer_history_notice', ['hasAcademicRecords'=>false])

                    <div id="mydivclass">
                        <div class="form-group" style="text-align:right">
                            <label>الصف</label>
                            <select name="class_change_id" id="classes_change" class="form-control dep"
                                style="min-height: 36px;direction: rtl" required>
                                <option value="">اختر الصف الدراسي</option>
                                @foreach ($classes as $class)
                                <option value="{{ $class->id }}">{{ $class->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-group" id="mydivroom" style="text-align:right">
                    </div>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-default" data-dismiss="modal">الغاء</a>
                    <button class="btn btn-info" type="submit">{{ __('student_transfer.ui.confirm_button') }}</button>
                </div>

            </form>


        </div>
    </div>
</div>


<div class="modal fade" id="update_teacher" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
    style="display: none; padding-right: 17px;">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form action="{{ route('teacher_update') }}" method="post" enctype="multipart/form-data">
                @csrf
                <input type="text" name="teacher_id" id="edit_teacher_id" hidden>
                <div class="modal-header">
                    <h2 class="modal-title" id="exampleModalLabel">تعديل معلومات مدرس</h2>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">×</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>الاسم الأول</label>
                        <input type="text" name="first_name" id="edit_first_name" class="form-control a" value=""
                            placeholder="اكتب اسمك الأول" maxlength="30" style="direction:rtl" required="">
                    </div>

                    <div class="form-group">
                        <label>الكنية</label>
                        <input type="text" name="last_name" id="edit_last_name" class="form-control b" value=""
                            placeholder="اكتب الكنية" maxlength="30" style="direction:rtl" required="">
                    </div>


                    <div class="form-group">
                        <label>تاريخ الولادة</label>
                        <input type="date" name="date_birth" id="edit_date_birth" class="form-control b" value=""
                            style="direction:rtl" placeholder="Type last name">
                    </div>

                    <div class="form-group">
                        <label>العنوان</label>
                        <input type="text" name="address" id="edit_address" class="form-control b" value=""
                            maxlength="100" placeholder="اكتب العنوان" style="direction:rtl">
                    </div>

                    <div class="form-group">
                        <label>الهاتف</label>
                        <input type="text" name="phone" id="edit_phone" class="form-control b" value=""
                            placeholder="اكتب رقم الهاتف" style="direction:rtl" maxlength="20" required="">
                    </div>

                    <div class="form-group">
                        <label>البريد الإلكتروني</label>
                        <input type="email" name="email" id="edit_email" class="form-control b email" value=""
                            maxlength="50" placeholder="اكتب البريد الالكتروني " required="">
                        <span class="text-danger error validate_email"></span>
                    </div>

                    <label for="" style="float: right;">كلمة المرور</label>
                    <br>
                    <small id="alert" style="color: #f00;"></small>


                    <div class="input-group mb-3">
                        <div class="input-group-prepend">
                            <span class="input-group-text" id="basic-addon1"><i class="fas fa-lock"></i></span>
                        </div>
                        <input name="password" id="edit_password" type="password" value="" size="15"
                            class="input form-control" id="password" placeholder="اكتب كلمة المرور"
                            aria-label="password" aria-describedby="basic-addon1">
                    </div>

                    <label style="float: right;">تأكيد كلمة المرور</label>
                    <br>

                    <div class="input-group mb-3">
                        <div class="input-group-prepend">
                            <span class="input-group-text" id="basic-addon1"><i class="fas fa-lock"></i></span>
                        </div>
                        <input name="password_confirmation" id="edit_password_confirmation" type="password" value=""
                            size="15" class="input form-control" id="password-confirm"
                            placeholder="أعد كتابة كلمة المرور" aria-label="password" aria-describedby="basic-addon1">
                    </div>

                    <div class="form-group">
                        <label for="">صورة المدرس</label>
                        <input type="file" name="image" id="edit_image" class="form-control">
                    </div>
                </div>
                <div class="modal-footer" style="text-align: right;direction: rtl;display: block;">
                    <a type="button" class="btn btn-secondary" data-dismiss="modal">إغلاق</a>
                    <button type="submit" class="btn btn-primary">حفظ</button>
                </div>
            </form>
        </div>
    </div>
</div>


<div class="modal fade financialaccountModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('invoice_store') }}" enctype="multipart/form-data">
                @csrf

                <div class="modal-header" style="direction:rtl">
                    <h4 class="modal-title">الحساب المالي &nbsp; <span class="student_name"
                            style="font-weight: bold; font-size: 20px"></span></h4>

                    <a class="btn btn-danger btn-sm details" style="    margin-right: 10rem;">تفاصيل</a>


                    <button type="button" class="close" style="margin: -1rem -1rem auto;" data-dismiss="modal"
                        aria-hidden="true">&times;</button>


                </div>
                <div class="modal-body">


                    <input type="hidden" name="student_id" id="student_financial_id">
                    <input type="hidden" name="class_id" id="class_id">

                    <div class="row" style="text-align: center">
                        <div class="col-4">
                            <label style="font-weight: bold; font-size: 18px; " class="text-primary">الكامل</label>

                        </div>

                        <div class="col-4">
                            <label style="font-weight: bold; font-size: 18px; " class="text-success"> المدفوع</label>
                        </div>
                        <div class="col-4">
                            <label style="font-weight: bold; font-size: 16px; " class="text-warning"> المتبقي</label>

                        </div>
                    </div>

                    <div class="row" style="text-align: center">
                        <div class="col-4">
                            <label style="padding: 20px;font-size: 20px" id="full_account"
                                class="badge badge-primary"></label>
                        </div>

                        <div class="col-4">
                            <label for="" style="padding: 20px;font-size: 20px" class="badge badge-success"
                                id="amount_paid"></label>

                        </div>

                        <div class="col-4">
                            <label for="" style="padding: 20px;font-size: 20px" class="badge badge-warning"
                                id="remaining_account"></label>

                        </div>
                    </div>

                    <br>

                    <button type="button" class="btn btn-primary btn-block add_reciept" data-toggle="collapse"
                        data-target="#demo"> اضافة فاتورة</button>
                    <div id="demo" class="collapse">

                        <br>

                        <div class="form-group" style="text-align:right">
                            <label>رقم الفاتورة</label>
                            <input type="text" name="invoice_number" class="form-control b" value="" maxlength="20">
                        </div>
                        <div class="form-group" style="text-align:right">
                            <label>المبلغ المدفوع</label>
                            <input type="number" name="invoice_amount" class="form-control" id="invoice_amount"
                                value="">
                        </div>
                                  <div class="form-group" style="text-align:right">
                            <label>نوع الدفع </label>
                            <input type="text" name="payment_type" class="form-control" id="payment_type"
                                value="">
                        </div>
                        <div class="form-group" style="text-align:right">
                            <label> اسم البنك</label>
                            <input type="text" name="bank_name" class="form-control" id="bank_name"
                                value="">
                        </div>

                        <div class="modal-footer">
                            <a class="btn btn-default" data-dismiss="modal">الغاء</a>
                            <button class="btn btn-info">حفظ</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>


<div class="modal fade changeLangModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{route('change_lang')}}" enctype="multipart/form-data">
                @csrf

                <div class="modal-header" style="direction:rtl">
                    <h4 class="modal-title"> تغيير لغة الطالب &nbsp; <span class="student_name"
                            style="font-weight: bold; font-size: 20px"></span></h4>

                    <button type="button" class="close" style=" margin: -1rem -1rem auto;" data-dismiss="modal"
                        aria-hidden="true">&times;</button>

                </div>
                <div class="modal-body">

                    <input type="hidden" name="student_id" id="student_change_lang_id">

                    <div class="wrapper_lang">
                        <input type="radio" class="select_lang" name="select_lang" id="option-lang1" value="0" required>
                        <input type="radio" class="select_lang" name="select_lang" id="option-lang2" value="1" required>

                        <label for="option-lang2" class="option option-lang2">
                            <div class="dot"></div>
                            <span>روسي </span>

                        </label>

                        <label for="option-lang1" class="option option-lang1">
                            <div class="dot"></div>
                            <span> فرنسي</span>

                        </label>
                    </div>
                    <div class="modal-footer">
                        <a class="btn btn-default" data-dismiss="modal">إالغاء</a>
                        <button class="btn btn-info">إرسال</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>


<div class="modal fade sendMessageModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('send_message') }}" enctype="multipart/form-data">
                @csrf

                <div class="modal-header" style="direction:rtl">
                    <h4 class="modal-title">إرسال رسالة &nbsp; <span class="student_name"
                            style="font-weight: bold; font-size: 20px"></span></h4>
                    <button type="button" class="close" style=" margin: -1rem -1rem auto;" data-dismiss="modal"
                        aria-hidden="true">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="student_id" id="student_send_message_id">
                    <div class="form-group">

                        <textarea name="message" style="direction:rtl; text-alighn:right" class="form-control" autofocus
                            id="" cols="30" rows="6">

                            </textarea>

                    </div>
                    <div class="modal-footer">
                        <a class="btn btn-default" data-dismiss="modal">إالغاء</a>
                        <button class="btn btn-info">إرسال</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>



<div class="modal fade" id="create_teacher" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
    style="display: none; padding-right: 17px;">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form action="{{ route('teacher_store') }}" method="post" enctype="multipart/form-data">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title" id="exampleModalLabel">إنشاء مدرس</h2>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">×</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>الاسم الأول</label>
                        <input type="text" name="first_name" class="form-control a" value=""
                            placeholder="اكتب اسمك الأول" maxlength="30" style="direction:rtl" required="">
                    </div>

                    <div class="form-group">
                        <label>الكنية</label>
                        <input type="text" name="last_name" class="form-control b" value="" placeholder="اكتب الكنية"
                            maxlength="30" style="direction:rtl" required="">
                    </div>


                    <div class="form-group">
                        <label>تاريخ الولادة</label>
                        <input type="date" name="date_birth" class="form-control b" value="" style="direction:rtl"
                            placeholder="Type last name">
                    </div>

                    <div class="form-group">
                        <label>العنوان</label>
                        <input type="text" name="address" class="form-control b" value="" maxlength="100"
                            placeholder="اكتب العنوان" style="direction:rtl">
                    </div>

                    <div class="form-group">
                        <label>الهاتف</label>
                        <input type="text" name="phone" class="form-control b" value="" placeholder="اكتب رقم الهاتف"
                            style="direction:rtl" maxlength="20" required="">
                    </div>

                    <div class="form-group">
                        <label>البريد الإلكتروني</label>
                        <input type="email" name="email" class="form-control b email" value="" maxlength="50"
                            placeholder="اكتب البريد الالكتروني " required="">
                        <span class="text-danger error validate_email"></span>
                    </div>

                    <label for="" style="float: right;">كلمة المرور</label>
                    <br>
                    <small id="alert" style="color: #f00;"></small>


                    <div class="input-group mb-3">
                        <div class="input-group-prepend">
                            <span class="input-group-text" id="basic-addon1"><i class="fas fa-lock"></i></span>
                        </div>
                        <input name="password" type="password" value="" size="15" class="input form-control"
                            id="password" placeholder="اكتب كلمة المرور" required="true" aria-label="password"
                            aria-describedby="basic-addon1">
                    </div>

                    <label style="float: right;">تأكيد كلمة المرور</label>
                    <br>

                    <div class="input-group mb-3">
                        <div class="input-group-prepend">
                            <span class="input-group-text" id="basic-addon1"><i class="fas fa-lock"></i></span>
                        </div>
                        <input name="password_confirmation" type="password" value="" size="15"
                            class="input form-control" id="password-confirm" placeholder="أعد كتابة كلمة المرور"
                            required="true" aria-label="password" aria-describedby="basic-addon1">
                    </div>

                    <div class="form-group">
                        <label for="">صورة المدرس</label>
                        <input type="file" name="image" class="form-control">
                    </div>
                </div>
                <div class="modal-footer" style="text-align: right;direction: rtl;display: block;">
                    <a type="button" class="btn btn-secondary" data-dismiss="modal">إغلاق</a>
                    <button type="submit" class="btn btn-primary">حفظ</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="card v2-card student-panel">
    <div class="card-body student-panel__body" style="text-align: right;">
        <div class="student-panel__toolbar">
        <div class="student-panel__controls">
        <div class="student-panel__filters">

            {{-- <select class="form-control col-12 col-lg-3" id="stage_id_filter">
                <option value="0">اختر المرحلة </option>
                @foreach ($stages as $stage)
                <option value="{{ $stage->id }}">{{ $stage->name }}</option>
                @endforeach
            </select> --}}
            <select class="form-control" id="class_id_filter">
                <option value="">اختر صف</option>

                @foreach ($classes as $class)
                <option value="{{ $class->id }}">{{ $class->name }}</option>
                @endforeach
            </select>

            <select class="form-control" id="room_id_filter">
                <option value="">اختر شعبة</option>
            </select>
        </div>
        <div class="student-panel__search"></div>
        </div>
        <div class="student-panel__actions">
         <button type="button" id="bulk-transfer-open" class="btn btn-primary" disabled>
             {{ html_entity_decode(__('student_transfer.ui.bulk_action')) }}
         </button>
         @can('Account_Information_student')
         <button type="button" class="btn btn-info" data-toggle="modal" data-target="#studentAccountExportModal">
             <i class="fas fa-file-export ml-1"></i> تصدير حسابات الطلاب
         </button>
         @endcan
         @can('create_student')
        <a  class="btn  btn-success" data-toggle="modal" data-target=".createStudentModal"
            >إضافة طالب</a>
            {{-- <a   target="_blank" href="{{ route('st_import') }}" class="btn  btn-success"
            > استيراد الطلاب </a> --}}
           @endcan

             {{-- @can('export_student')
            <a class="btn btn-success" data-target="#selectexport" data-toggle="modal"> تصدير الطلاب
            </a>
             @endcan --}}
               {{-- @can('student_details_department')
             <a class="btn btn-success"   href="{{ route('student_details_department') }}"    >   تفاصيل حسب الأقسام
             </a>
              @endcan --}}
        </div>
        </div>
        <div class="bulk-transfer-selection" id="bulk-transfer-selection" dir="rtl">
            <label for="bulk-transfer-select-visible">
                <input type="checkbox" id="bulk-transfer-select-visible" class="bulk-transfer-select">
                {{ html_entity_decode(__('student_transfer.ui.select_visible')) }}
            </label>
            <span id="bulk-transfer-count"></span>
        </div>
               
@can('student_phone')
                    <input type="hidden"  id="hidden_student_phone" value="1">
                        @endcan
         <div class="table-responsive">
            <table class="table align-items-center" id="table_xx">
                <thead class="thead-light">
                    <tr>
                        <th scope="col" class="text-center">
                            <input type="checkbox" id="bulk-transfer-select-all" class="bulk-transfer-select" aria-label="{{ html_entity_decode(__('student_transfer.ui.select_all')) }}">
                        </th>
                        <!--<th scope="col" class="sort" data-sort="budget">رقم الطالب  </th>-->
                        <th scope="col" class="sort" data-sort="budget">رقم السجل العام   </th>
                        <th scope="col" class="sort" data-sort="budget">الإسم الأول</th>
                        <th scope="col" class="sort" data-sort="status">الكنية</th>
                        <th scope="col" class="sort" data-sort="completion">العنوان</th>
                                       @can('student_phone')
                        <th scope="col" class="sort" data-sort="completion">الهاتف</th>
                       @endcan
                        <th scope="col" class="sort" data-sort="completion">الصورة</th>
                        <th scope="col" class="sort" data-sort="completion">الصف</th>
                        <th scope="col" class="sort" data-sort="completion">الشعبة</th>
                        <th scope="col" class="sort" data-sort="completion">العمليات</th>
                    </tr>
                </thead>
                <tbody>

                </tbody>
            </table>

        </div>
    </div>
</div>
@can('students')
<div class="modal fade" id="archiveStudentModal" tabindex="-1" role="dialog" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><form method="post" action="{{ route('admin.students.lifecycle_archive_action') }}" class="modal-content" dir="rtl">@csrf
  <input type="hidden" name="return_context" value="students">
  <input type="hidden" name="list_class_id" id="archive-list-class-id">
  <input type="hidden" name="list_room_id" id="archive-list-room-id">
  <input type="hidden" name="list_stage_id" id="archive-list-stage-id">
  <input type="hidden" name="list_search" id="archive-list-search">
  <input type="hidden" name="list_start" id="archive-list-start">
  <input type="hidden" name="list_length" id="archive-list-length">
  <div class="modal-header"><h5 class="modal-title">&#1571;&#1585;&#1588;&#1610;&#1601; &#1575;&#1604;&#1591;&#1575;&#1604;&#1576; <span id="archive-student-name"></span></h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
  <div class="modal-body"><input type="hidden" name="student_id" id="archive-student-id"><p class="text-muted">&#1587;&#1610;&#1578;&#1605; &#1573;&#1610;&#1602;&#1575;&#1601; &#1575;&#1604;&#1591;&#1605;&#1604;&#1610;&#1575;&#1578; &#1575;&#1604;&#1581;&#1575;&#1604;&#1610;&#1577; &#1605;&#1593; &#1575;&#1604;&#1581;&#1601;&#1575;&#1592; &#1593;&#1604;&#1609; &#1575;&#1604;&#1581;&#1587;&#1575;&#1576; &#1608;&#1575;&#1604;&#1587;&#1580;&#1604;.</p><textarea name="reason" class="form-control" required placeholder="&#1587;&#1576;&#1576; &#1575;&#1604;&#1571;&#1585;&#1588;&#1601;&#1577;"></textarea></div>
  <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">&#1573;&#1604;&#1594;&#1575;&#1569;</button><button class="btn btn-warning">&#1571;&#1585;&#1588;&#1601;&#1577;</button></div>
 </form></div>
</div>
@endcan
@can('Account_Information_student')
<div class="modal fade" id="studentAccountExportModal" tabindex="-1" role="dialog" aria-labelledby="studentAccountExportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
    <form action="{{ route('admin.students.export_accounts') }}" method="post" id="student-account-export-form" dir="rtl" class="w-100">
        @csrf
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="studentAccountExportModalLabel">تصدير حسابات الطلاب</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <div class="modal-body">
                <div class="form-group">
                    <label for="student-account-export-class">الصف</label>
                    <select name="class_id" id="student-account-export-class" class="form-control" required>
                            <option value="">اختر الصف</option>
                            @foreach ($classes as $item)
                                <option value="{{ $item->id }}"> {{ $item->name }} </option>
                            @endforeach
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="student-account-export-room">الشعبة</label>
                    <select name="room_id" id="student-account-export-room" class="form-control" required disabled>
                        <option value="">اختر الصف أولاً</option>
                    </select>
                    <small id="student-account-export-room-message" class="form-text text-muted"></small>
                </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
          <button type="submit" class="btn btn-primary" id="student-account-export-submit" disabled>تصدير الحسابات</button>
        </div>
    </div>
    </form>
    </div>
  </div>
@endcan
<div class="modal fade" id="bulkStudentTransferModal" tabindex="-1" role="dialog" aria-labelledby="bulkStudentTransferModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" dir="rtl">
            <form method="POST" action="{{ route('student_bulk_transfer') }}" id="bulk-student-transfer-form">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="bulkStudentTransferModalLabel">{{ html_entity_decode(__('student_transfer.ui.bulk_action')) }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ html_entity_decode(__('student_transfer.ui.close')) }}"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p id="bulk-transfer-review" class="text-muted"></p>
                    <div class="form-group">
                        <label for="bulk-transfer-target-class">{{ html_entity_decode(__('student_transfer.ui.target_class')) }}</label>
                        <select name="class_change_id" id="bulk-transfer-target-class" class="form-control" required>
                            <option value="">{{ html_entity_decode(__('student_transfer.ui.choose_class')) }}</option>
                            @foreach ($classes as $class)
                                <option value="{{ $class->id }}">{{ $class->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="bulk-transfer-target-room">{{ html_entity_decode(__('student_transfer.ui.target_section')) }}</label>
                        <select name="room_change_id" id="bulk-transfer-target-room" class="form-control" required disabled>
                            <option value="">{{ html_entity_decode(__('student_transfer.ui.choose_section')) }}</option>
                        </select>
                        <small id="bulk-transfer-room-message" class="form-text text-muted"></small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ html_entity_decode(__('student_transfer.ui.cancel')) }}</button>
                    <button type="submit" class="btn btn-primary" id="bulk-transfer-submit" disabled>{{ html_entity_decode(__('student_transfer.ui.confirm_button')) }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('js')







<script src="https://cdn.datatables.net/buttons/2.3.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.2/js/buttons.html5.min.js"></script>
<script>

$(document).on('click', '.archive-student', function () {
    $('#archive-student-id').val($(this).data('id'));
    $('#archive-student-name').text(' - ' + ($(this).data('name') || ''));
    $('#archiveStudentModal .modal-body p').text(@json(__('student_lifecycle.ui.archive_explanation')));
});

function captureStudentListContext() {
    $('#archive-list-class-id').val($('#class_id_filter').val() || '');
    $('#archive-list-room-id').val($('#room_id_filter').val() || '');
    $('#archive-list-stage-id').val($('#stage_id_filter').val() || '');

    if (typeof table_test !== 'undefined' && table_test.search) {
        $('#archive-list-search').val(table_test.search() || '');
        var pageInfo = table_test.page.info();
        $('#archive-list-start').val(pageInfo.start || 0);
        $('#archive-list-length').val(pageInfo.length || 10);
    }
}

$(document).on('submit', '#archiveStudentModal form', captureStudentListContext);

    var i=0;
    var v=0;
var x=[];
var obj ={ };
var obj1={ };
@php
$studentListContext = [
    'class_id' => request('list_class_id'),
    'room_id' => request('list_room_id'),
    'stage_id' => request('list_stage_id'),
    'search' => request('list_search'),
    'start' => request('list_start'),
    'length' => request('list_length'),
];
@endphp
var studentListContext = @json($studentListContext);
var restoringStudentListContext = false;
var restoredStudentListRoomId = null;

console.log(obj);
if($('#hidden_student_phone').val()==1){
    var table_test = $('#table_xx').DataTable({

        processing: true,
        oLanguage: {
            sProcessing: "<h1>Proccessing</h1>"
        },
        serverSide: true,
        "pageLength": parseInt(studentListContext.length || 10, 10),
        "displayStart": parseInt(studentListContext.start || 0, 10),
        "ajax": {
            "type": "GET",
            "url": "{{ route('getstudents') }}",
            data: function (d) {
                d.class_id = $('#class_id_filter').val();
                d.room_id = $('#room_id_filter').val();
                d.stage_id = $('#stage_id_filter').val();

            },
            "type": "GET",
            "dataSrc": function (json) {
                console.log(json.aaData);

                return json.aaData;
            }
        },

        columns: [
            {
                data: 'id',
                orderable: false,
                searchable: false,
                render: function (data, type, full) {
                    var name = $('<div>').text((full.first_name || '') + ' ' + (full.last_name || '')).html();
                    return '<input type="checkbox" class="bulk-transfer-student bulk-transfer-select" data-student-id="' + full.id + '" data-student-name="' + name + '" aria-label="{{ html_entity_decode(__('student_transfer.ui.select_student')) }}">';
                }
            },
            // {

            //     data: 'id',
            //     render: function (data, type, full) {

            //         if(full.room[0].id==v  && (full.id in obj)!=true ){
            //             i= i+1;

            //             console.log(i);
            //           obj[full.id]=i;
            //             obj1[full.room[0].id]=obj;
            //             }else if((full.id in obj)!=true && jQuery.inArray(full.room[0].id,x)==-1) {

            //                 i=1;
            //                  x.push(full.room[0].id)
            //                 obj[full.id]=i;
            //                  obj1[full.room[0].id]=obj;
            //                                       ;

            //             }

            //                                         console.log(obj1);

            //         return `${obj[full.id]}`;
            //     },orderable : false
            //     },

               {

                data: 'id',
                render: function (data, type, full) {
                    return  `${full.public_record_number}`;
                },orderable : false
            },

        {

                data: 'id',
                render: function (data, type, full) {
                    return  `${full.first_name}`;
                },orderable : false
            },
            {
                data: 'id',
                render: function (data, type, full) {
                    return `${full.last_name}`;
                },orderable : false
            },
            {
                data: 'id',
                render: function (data, type, full) {
                    return `${full.address}`;
                },orderable : false
            },
            {
                data: 'id',
                render: function (data, type, full) {
                    return `   ${full.details.phone != null ? full.details.phone : ''} `;
                },orderable : false
            },
            {
                data: 'id',
                render: function (data, type, full) {
                    return `${full.details.personal_image != null ? `<img width="80" height="80" src="{!! asset('storage') !!}/${full.details.personal_image}" >` : ""}`;
                },orderable : false
            },

            {
                data: 'id',
                render: function (data, type, full) {
                    const currentRoom = Array.isArray(full.room) && full.room.length ? full.room[0] : null;
                    const currentClass = currentRoom && currentRoom.classes ? currentRoom.classes : null;
                    return `${currentClass ? currentClass.name : ""}`;
                },orderable : false
            },
            {
                data: 'id',
                render: function (data, type, full) {
                     const currentRoom = Array.isArray(full.room) && full.room.length ? full.room[0] : null;
                     return `${currentRoom ? currentRoom.name : ""}`;
                },orderable : false
            },
            {

                data: 'id',
                render: function (data, type, full) {
                    return ` @can('students')
                    <a class="archive-student" data-toggle="modal" data-target="#archiveStudentModal" data-id="${full.id}" data-name="${ full.first_name+" "+full.last_name }" title="&#1571;&#1585;&#1588;&#1610;&#1601;&#1577; &#1575;&#1604;&#1591;&#1575;&#1604;&#1576;"><i class="fa fa-archive" style="color:#d39e00;font-size:medium"></i></a>
                    @endcan
                    @can('update_student')
                    <div class="dropdown" style="display: inline-block;">
                    <a class="btn btn-sm btn-icon-only text-light" href="#" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-ellipsis-v"></i>
                    </a>
                    <div class="dropdown-menu dropdown-menu-right dropdown-menu-arrow ">
        <a href=".changeStudentModal" class="dropdown-item change_student" data-toggle="modal" data-id="${full.id}" data-name="${ full.first_name+" "+full.last_name }" style="
                    direction: ltr;"><i class="fa fa-random"></i>{{ __('student_transfer.change_action') }}</a>
        <a href=".financialaccountModal" class="dropdown-item financial_account" data-toggle="modal" data-id="${full.id}" data-name="${ full.first_name+" "+full.last_name }" data-class="${ full.room && full.room[0] && full.room[0].classes ? full.room[0].classes.id : '0' }" style="
                    direction: ltr;"><i class="fa fa-folder"></i>الحساب المالي</a>
                    

                    <a href=".changeLangModal" class="dropdown-item change_lang" data-toggle="modal" data-id="${full.id}" data-lang="${ full.lang }" style="direction: ltr;"><i class="fa fa-folder"></i> تغيير لغة الطالب</a>
                </div>
                </div>
                @endcan

           
                @can('update_student')
                <a href="{{ url('SMT/admin/students/student_details') }}/${full.id}"  style="color: #0083FF"><i class="fa fa-eye fa-2x" style="color: #008CC4;font-size: medium"></i></a>
             
                                    <a href="{{ url('SMT/admin/students/student_vaccines') }}/${full.id}"  style="color: #0083FF"><i class="fa fa-heartbeat" style="color: #008CC4"></i></a>

                 @endcan
                @can('Account_Information_student')
                ${studentAccountTrigger(full)}
                   @endcan



                </a>
                 @can('delete_student')
                <a class="delete_class_modal" data-toggle="modal" data-target="#delete_class" data-name="${ full.first_name+" "+full.last_name }" data-id="${ full.id }"  > <i class="fa fa-trash-alt fa-2x" style="color: red;font-size: medium"></i> </a>
                @endcan `;
                },orderable : false
            },

        ],
        drawCallback: function () {
            var info = this.api().page.info();
            if (info.start > 0 && info.recordsDisplay === 0) {
                this.api().page('previous').draw('page');
            }
        },
        // dom: 'Bfrtip',
        buttons: [

            'excelHtml5',

        ]


    });
}
else{
      var table_test = $('#table_xx').DataTable({

        processing: true,
        oLanguage: {
            sProcessing: "<h1>Proccessing</h1>"
        },
        serverSide: true,
        "pageLength": parseInt(studentListContext.length || 10, 10),
        "displayStart": parseInt(studentListContext.start || 0, 10),
        "ajax": {
            "type": "GET",
            "url": "{{ route('getstudents') }}",
            data: function (d) {
                d.class_id = $('#class_id_filter').val();
                d.room_id = $('#room_id_filter').val();
                d.stage_id = $('#stage_id_filter').val();
            },
            "type": "GET",
            "dataSrc": function (json) {
                console.log(json.aaData);

                return json.aaData;
            }
        },

        columns: [
            {
                data: 'id',
                orderable: false,
                searchable: false,
                render: function (data, type, full) {
                    var name = $('<div>').text((full.first_name || '') + ' ' + (full.last_name || '')).html();
                    return '<input type="checkbox" class="bulk-transfer-student bulk-transfer-select" data-student-id="' + full.id + '" data-student-name="' + name + '" aria-label="{{ html_entity_decode(__('student_transfer.ui.select_student')) }}">';
                }
            },
            // {

            //     data: 'id',
            //     render: function (data, type, full) {

            //         if(full.room[0].id==v  && (full.id in obj)!=true ){
            //             i= i+1;

            //             console.log(i);
            //           obj[full.id]=i;
            //             obj1[full.room[0].id]=obj;
            //             }else if((full.id in obj)!=true && jQuery.inArray(full.room[0].id,x)==-1) {

            //                 i=1;
            //                  x.push(full.room[0].id)
            //                 obj[full.id]=i;
            //                  obj1[full.room[0].id]=obj;
            //                                       ;

            //             }

            //                                         console.log(obj1);

            //         return `${obj[full.id]}`;
            //     },orderable : false
            //     },

               {

                data: 'id',
                render: function (data, type, full) {
                    return  `${full.id}`;
                },orderable : false
            },

        {

                data: 'id',
                render: function (data, type, full) {
                    return  `${full.first_name}`;
                },orderable : false
            },
            {
                data: 'id',
                render: function (data, type, full) {
                    return `${full.last_name}`;
                },orderable : false
            },
            {
                data: 'id',
                render: function (data, type, full) {
                    return `${full.address}`;
                },orderable : false
            },

            {
                data: 'id',
                render: function (data, type, full) {
                    return `${full.details.personal_image != null ? `<img width="80" height="80" src="{!! asset('storage') !!}/${full.details.personal_image}" >` : ""}`;
                },orderable : false
            },

            {
                data: 'id',
                render: function (data, type, full) {
                    const currentRoom = Array.isArray(full.room) && full.room.length ? full.room[0] : null;
                    const currentClass = currentRoom && currentRoom.classes ? currentRoom.classes : null;
                    return `${currentClass ? currentClass.name : ""}`;
                },orderable : false
            },
            {
                data: 'id',
                render: function (data, type, full) {
                    const currentRoom = Array.isArray(full.room) && full.room.length ? full.room[0] : null;
                    v = currentRoom ? currentRoom.id : 0;
                    return `${currentRoom ? currentRoom.name : ""}`;
                },orderable : false
            },
            {

                data: 'id',
                render: function (data, type, full) {
                    return ` @can('students')
                    <a class="archive-student" data-toggle="modal" data-target="#archiveStudentModal" data-id="${full.id}" data-name="${ full.first_name+" "+full.last_name }" title="&#1571;&#1585;&#1588;&#1610;&#1601;&#1577; &#1575;&#1604;&#1591;&#1575;&#1604;&#1576;"><i class="fa fa-archive" style="color:#d39e00;font-size:medium"></i></a>
                    @endcan
                    @can('update_student')
                    <div class="dropdown" style="display: inline-block;">
                    <a class="btn btn-sm btn-icon-only text-light" href="#" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-ellipsis-v"></i>
                    </a>
                    <div class="dropdown-menu dropdown-menu-right dropdown-menu-arrow ">
        <a href=".changeStudentModal" class="dropdown-item change_student" data-toggle="modal" data-id="${full.id}" data-name="${ full.first_name+" "+full.last_name }" style="
                    direction: ltr;"><i class="fa fa-random"></i>{{ __('student_transfer.change_action') }}</a>

        <a href=".financialaccountModal" class="dropdown-item financial_account" data-toggle="modal" data-id="${full.id}" data-name="${ full.first_name+" "+full.last_name }" data-class="${ full.room && full.room[0] && full.room[0].classes ? full.room[0].classes.id : '0' }" style="
                    direction: ltr;"><i class="fa fa-folder"></i>الحساب المالي</a>
                    
                    <a href=".changeLangModal" class="dropdown-item change_lang" data-toggle="modal" data-id="${full.id}" data-lang="${ full.lang }" style="direction: ltr;"><i class="fa fa-folder"></i> تغيير لغة الطالب</a>
                </div>
                </div>
                @endcan

                 <a style="" href="{{ url('SMT/admin/student_attendance_month') }}/${full.id}/${ full.room[0] != null ? full.room[0].id : '0' }" class=" " title="دفتر الحضور">
                            <i class="fa fa-check-square fa-2x" style="color: #1964aa;font-size: medium"></i>
                </a>
                @can('update_student')
                <a href="{{ url('SMT/admin/students/student_details') }}/${full.id}"  style="color: #0083FF"><i class="fa fa-eye fa-2x" style="color: #008CC4;font-size: medium"></i></a>
              <a href="{{ url('SMT/admin/students/student_vaccines') }}/${full.id}"  style="color: #0083FF"><i class="fa fa-heartbeat" style="color: #008CC4"></i></a>

                 @endcan
                @can('Account_Information_student')
                ${studentAccountTrigger(full)}
                   @endcan

                 @can('delete_student')
                <a class="delete_class_modal" data-toggle="modal" data-target="#delete_class" data-name="${ full.first_name+" "+full.last_name }" data-id="${ full.id }"  > <i class="fa fa-trash-alt fa-2x" style="color: red;font-size: medium"></i> </a>
                @endcan `;
                },orderable : false
            },

        ],
        drawCallback: function () {
            var info = this.api().page.info();
            if (info.start > 0 && info.recordsDisplay === 0) {
                this.api().page('previous').draw('page');
            }
        },
        // dom: 'Bfrtip',
        buttons: [

            'excelHtml5',

        ]


    });
}

    function mountStudentToolbar() {
        var wrapper = $('#table_xx_wrapper');
        var search = wrapper.find('.dataTables_filter');
        var searchHost = $('.student-panel__search');

        if (search.length && searchHost.length) {
            search.appendTo(searchHost.empty()).css('display', 'block');
            search.find('label').contents().filter(function () {
                return this.nodeType === 3;
            }).remove();
            search.find('input').attr('placeholder', 'بحث سريع في السجلات');
        }
    }

    function enableStudentSidebarToggle() {
        var shell = document.getElementById('v2-shell');
        var toggle = document.getElementById('v2-sidebar-toggle');
        if (!shell || !toggle) {
            return;
        }

        toggle.classList.remove('d-lg-none');
        toggle.classList.add('v2-student-toggle');

        var media = window.matchMedia('(min-width: 993px)');
        var storageKey = 'studentsSidebarCollapsed';

        function syncSidebarState() {
            if (media.matches) {
                if (window.localStorage.getItem(storageKey) === '1') {
                    shell.classList.add('student-sidebar-collapsed');
                } else {
                    shell.classList.remove('student-sidebar-collapsed');
                }
                shell.classList.remove('sidebar-open');
            } else {
                shell.classList.remove('student-sidebar-collapsed');
            }
        }

        toggle.addEventListener('click', function (e) {
            if (!media.matches) {
                return;
            }

            e.preventDefault();
            e.stopImmediatePropagation();
            shell.classList.toggle('student-sidebar-collapsed');
            window.localStorage.setItem(storageKey, shell.classList.contains('student-sidebar-collapsed') ? '1' : '0');
        }, true);

        if (media.addEventListener) {
            media.addEventListener('change', syncSidebarState);
        } else if (media.addListener) {
            media.addListener(syncSidebarState);
        }

        syncSidebarState();
    }

    mountStudentToolbar();
    enableStudentSidebarToggle();



    $('#room_id_filter,#stage_id_filter').change(function () {
        table_test.draw();
    })



    $(document).on('click', '.delete_class_modal', function (e) {
        $('#delete_class_id').val($(this).data('id'));
        $('#student-delete-form [name=password]').val('');
        $('#student-delete-errors').empty().prop('hidden', true);
        $('#h4_text').text(" هل انت متأكد من حذف الطالب " + " " + $(this).data('name'));
    });


    $(document).on('click', '.change_lang', function () {

        $('#student_change_lang_id').val($(this).data('id'));

        if ($(this).data('lang') == '0') {
            $('#option-lang1').prop("checked", true);

        } else if ($(this).data('lang') == '1') {
            $('#option-lang2').prop("checked", true);
        }

    });


    $(document).on('click', '.edit_teacher', function (e) {
        var data = $(this).data('data');

        $('#edit_teacher_id').val(data.id);
        $('#edit_first_name').val(data.first_name);
        $('#edit_last_name').val(data.last_name);
        $('#edit_date_birth').val(data.date_birth);
        $('#edit_address').val(data.address);
        $('#edit_phone').val(data.phone);
        $('#edit_email').val(data.email);

        console.log(data.id);
    });



    $(document).on('click', '.financial_account', function () {
        var student_id = $(this).data('id');
        var class_id = $(this).data('class');
        var student_name = $(this).data('name');

        $('#student_financial_id').val($(this).data('id'));
        $('#class_id').val($(this).data('class'));
        $('.student_name').text($(this).data('name'));

        var url = "{{ URL::to('SMT/admin/students/invoices_details')}}/" + student_id;
        $('.details').attr('href',url);
        var url = "{{ URL::to('SMT/admin/students/remain_account') }}/" + student_id + "/" + class_id;
        $.ajax({
            url: url,
            type: "get",
            contentType: 'application/json',
            success: function (data) {
console.log(data);
                $('#full_account').text(data.full_amount);
                $('#remaining_account').text(data.remain_amount);
                $('#amount_paid').text(data.amount_paid);

                $('#invoice_amount').attr('max', data.remain_amount);

                if (data.remain_amount == 0) {

                    $('.add_reciept').hide();

                } else {
                    $('.add_reciept').show();

                }

            },

        });

    });



    $(document).on('change', '#classes', function () {
        var class_id = $(this).val();

        var url = "{{ URL::to('SMT/admin/classes/rooms') }}/" + class_id;
        $('#class_room').prop('disabled', true).empty().append('<option value="">' + @json(__('admin.students.validation.rooms_loading')) + '</option>');
        if (!class_id) {
            $('#class_room').empty().append('<option value="">' + @json(__('admin.students.validation.choose_section')) + '</option>');
            return;
        }
        $.ajax({
            url: url,
            type: "get",
            contentType: 'application/json',
            success: function (data) {

                $('#class_room').empty();
                var type = `

                    <option value="">اختر الشعبة الدراسية</option>

                    `;

                $.each(data, function (key, value) {


                    type += `
<option value="${value.id}">${value.name}</option>

                      `;

                });


                $('#class_room').append(type);
                var oldRoomId = $('#class_room').data('old-room-id');
                if (oldRoomId) {
                    $('#class_room').val(String(oldRoomId));
                    $('#class_room').removeData('old-room-id');
                }
                $('#class_room').prop('disabled', false);

            },
            error: function (xhr) {
                $('#class_room').prop('disabled', false).empty().append('<option value="">' + @json(__('admin.students.validation.choose_section')) + '</option>');
            }

        });
    });


    $(document).on('change', '#class_id_filter', function () {

        var year_id = $('#years').val();
        var class_id = $(this).val();
        var url = "{{ URL::to('SMT/admin/classes/rooms2') }}/" + class_id + "/" + year_id;
        $.ajax({
            url: url,
            type: "get",
            contentType: 'application/json',
            success: function (data) {
                $('#room_id_filter').empty();
                $('#room_id_filter').append(`<option value="">اختر الشعبة </option>`);
                $.each(data, function (key, value) {
                    $('#room_id_filter').append(
                        `<option value="${value.id}">${value.name}</option>`);
                });
                if (restoringStudentListContext && restoredStudentListRoomId) {
                    $('#room_id_filter').val(String(restoredStudentListRoomId));
                }
                 table_test.draw();
                 restoringStudentListContext = false;
                 restoredStudentListRoomId = null;
            },


        });

    });

    function restoreStudentListContext() {
        if (studentListContext.search) {
            table_test.search(studentListContext.search);
        }

        if (studentListContext.class_id) {
            restoringStudentListContext = true;
            restoredStudentListRoomId = studentListContext.room_id || null;
            $('#class_id_filter').val(String(studentListContext.class_id)).trigger('change');
        } else if (studentListContext.search) {
            table_test.draw();
        }
    }

    restoreStudentListContext();

    $(document).on('change', '#stage_id_filter', function () {

// var year_id = $('#years').val();
var stage_id = $(this).val();
var url = "{{ URL::to('SMT/admin/stages_class') }}/" + stage_id ;
$.ajax({
    url: url,
    type: "get",
    contentType: 'application/json',
    success: function (data) {
        $('#class_id_filter').empty();
        $('#class_id_filter').append(`<option value="">اختر  الصف  </option>`);
        $.each(data, function (key, value) {
            $('#class_id_filter').append(
                `<option value="${value.id}">${value.name}</option>`);
        });
    },


});
});
$(document).on('change', '#stage_id_filter1', function () {

// var year_id = $('#years').val();
var stage_id = $(this).val();
var url = "{{ URL::to('SMT/admin/stages_class') }}/" + stage_id ;
$.ajax({
    url: url,
    type: "get",
    contentType: 'application/json',
    success: function (data) {
        $('#classes_select').empty();
        $('#classes_select').append(`<option value="">اختر  الصف  </option>`);
        $.each(data, function (key, value) {
            $('#classes_select').append(
                `<option value="${value.id}">${value.name}</option>`);
        });
    },


});
});




    $(document).on('change', '#classes_change', function () {
        $('#mydivroom').empty();

        var year_id = $('#years').val();
        var class_id = $(this).val();

        var type = "";

        var url = "{{ URL::to('SMT/admin/classes/rooms2') }}/" + class_id + "/" + year_id;
        $.ajax({
            url: url,
            type: "get",
            contentType: 'application/json',
            success: function (data) {
                if (!data.length) {
                    $('#mydivroom').html('<div class="alert alert-warning text-right">لا توجد شعب متاحة لهذا الصف في العام الدراسي النشط.</div>');
                    return;
                }
                var type = `
                <label>الشعبة</label>

                <select name="room_change_id" id="" class="form-control dep"
                    style="min-height: 36px;direction:rtl" required>
                    <option value="">اختر الشعبة الدراسية</option>

                    `;

                $.each(data, function (key, value) {
                    type += `<option value="${value.id}">${value.name}</option>`;
                });

                type += `</select>`;
                $('#mydivroom').append(type);
            },


        });
    });


    $(document).on('click', '.change_student', function () {

        $('.changeStudentModal .student-transfer-record-notice').prop('hidden', true);
        $('#mydivroom').empty();
        $('#student_id').val($(this).data('id'));

        var student_id = $(this).data('id');
        var student_name = $(this).data('name');
        var url = @json(route('student_detail_prev', ['student_id'=>'__STUDENT_ID__'])).replace('__STUDENT_ID__', encodeURIComponent(student_id));
        $.ajax({
            url: url,
            type: "get",
            contentType: 'application/json',
            success: function (data) {
                if (String($('.changeStudentModal input[name="student_id"]').val()) !== String(student_id)) return;
                $('.changeStudentModal .student-transfer-record-notice').prop('hidden', !data.has_academic_records);
                $('.student_name').text(student_name + " عام " + data.year_name + " كان" +
                    " في الصف  " + data.class_name + " " + data.room_name);
            },
            error: function (xhr) {

            }

        });

    });

    $('.changeStudentModal').on('hidden.bs.modal', function () {
        $('#student_id').val('');
        $('#old_class_id2').val('');
        $('#classes_change').val('');
        $('#mydivroom').empty();
    });



    $(document).on('click', '.student_less', function (e) {
        var student_id = $(this).data('id');
        e.preventDefault();
        $.ajax({
            type: 'post',
            url: "{{ route('student.less') }}",
            enctype: 'multipart/form-data',
            data: {
                '_token': "{{ csrf_token() }}",
                'id': student_id,
            },
            success: function (data) {
                $(`#super_${student_id}`).attr('style', 'color:blue');
                $(`#super_${student_id}`).parent().attr('class', 'student_super')
            },
        });
    });

    $(document).on('click', '.student_super', function (e) {
        var student_id = $(this).data('id');
        e.preventDefault();
        $.ajax({

            type: 'post',
            url: "{{ route('student.super') }}",
            enctype: 'multipart/form-data',
            data: {
                '_token': "{{ csrf_token() }}",
                'id': student_id,
            },


            success: function (data) {
                $(`#super_${student_id}`).attr('style', 'color:green');
                $(`#super_${student_id}`).parent().attr('class', 'student_less')
                swal({
                    title: "حسناً",
                    text: "! تمت العملية بنجاح",
                    icon: "success",
                    button: "OK",
                    timer: 2000
                });
            },

        });

    });
</script>


<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.js"></script>
<script>
    function studentAccountTrigger(student) {
        const link = document.createElement('a');
        link.className = 'share_teacher';
        link.href = '#user_name_modal';
        link.dataset.toggle = 'modal';
        link.dataset.target = '#user_name_modal';
        link.dataset.name = [student.first_name, student.last_name].filter(Boolean).join(' ');
        link.dataset.username = student.user && student.user.email || '';
        link.dataset.pass = student.user && student.user.view_password || 'غير متوفر';
        link.setAttribute('aria-label', 'بيانات حساب الطالب');
        link.innerHTML = '<i class="fa fa-send fa-2x" style="color:#0083ff;font-size:medium" aria-hidden="true"></i>';
        return link.outerHTML;
    }

    $(document).on("click", "#screenshot", function () {
        html2canvas(document.querySelector("#dvContainer")).then(canvas => {
            a = document.createElement('a');
            document.body.appendChild(a);
            a.download = $('#name_share').text() + ".png";
            a.href = canvas.toDataURL();
            a.click();
        });
    });

    $(document).on('change', '#student-account-export-class', function () {
        var classId = $(this).val();
        var $room = $('#student-account-export-room');
        var $submit = $('#student-account-export-submit');
        var $message = $('#student-account-export-room-message');

        $room.prop('disabled', true).empty().append('<option value="">جاري تحميل الشعب...</option>');
        $submit.prop('disabled', true);
        $message.text('');

        if (!classId) {
            $room.empty().append('<option value="">اختر الصف أولاً</option>');
            return;
        }

        $.ajax({
            url: "{{ route('admin.students.export_account_sections', ['class_id' => '__CLASS_ID__']) }}".replace('__CLASS_ID__', encodeURIComponent(classId)),
            type: 'get',
            dataType: 'json',
            success: function (data) {
                $room.empty().append('<option value="">اختر الشعبة</option>');
                var sections = data.sections || [];
                if (!sections.length) {
                    $message.text('لا توجد شعب لهذا الصف في العام الدراسي الحالي.');
                    return;
                }

                $.each(sections, function (key, value) {
                    $room.append($('<option>', { value: value.id, text: value.name }));
                });
                $room.prop('disabled', false);
            },
            error: function (xhr) {
                $room.empty().append('<option value="">تعذر تحميل الشعب</option>');
                var message = xhr.responseJSON && xhr.responseJSON.message
                    ? xhr.responseJSON.message
                    : 'تعذر تحميل الشعب. يرجى المحاولة مرة أخرى.';
                $message.text(message);
            }
        });
    });

    $(document).on('change', '#student-account-export-room', function () {
        var hasClass = !!$('#student-account-export-class').val();
        $('#student-account-export-submit').prop('disabled', !hasClass || !$(this).val());
    });

    $('#studentAccountExportModal').on('hidden.bs.modal', function () {
        $('#student-account-export-form')[0].reset();
        $('#student-account-export-room')
            .prop('disabled', true)
            .empty()
            .append('<option value="">اختر الصف أولاً</option>');
        $('#student-account-export-room-message').text('');
        $('#student-account-export-submit').prop('disabled', true);
    });

$(document).on('click', '.financial_account', function () {
        var student_id = $(this).data('id');
        var class_id = $(this).data('class');
        var student_name = $(this).data('name');

        $('#student_financial_id').val($(this).data('id'));
        $('#class_id').val($(this).data('class'));
        $('.student_name').text($(this).data('name'));

        var url ="{{ URL::to('SMT/admin/students/invoices_details')}}/"+student_id;
        // $('.details').attr('href',url);
        var url = "{{ URL::to('SMT/admin/students/remain_account') }}/" + student_id +"/"+ class_id;
        $.ajax({
        url: url,
        type: "get",
        contentType: 'application/json',
        success: function (data) {

                $('#full_account').text(data.full_amount);
                $('#remaining_account').text(data.remain_amount);
                $('#amount_paid').text(data.amount_paid);

                $('#invoice_amount').attr('max',data.remain_amount);

                // if(data.remain_amount==0){

                //     $('.add_reciept').hide();

                // }else{
                //     $('.add_reciept').show();

                // }

            },

        });

});



    $(document).on('click', '.edit_teacher', function (e) {
        var data = $(this).data('data');

        $('#edit_teacher_id').val(data.id);
        $('#edit_first_name').val(data.first_name);
        $('#edit_last_name').val(data.last_name);
        $('#edit_date_birth').val(data.date_birth);
        $('#edit_address').val(data.address);
        $('#edit_phone').val(data.phone);
        $('#edit_email').val(data.email);

        console.log(data.id);
    });
    $(".english_name").keypress(function (event) {
        var ew = event.which;
        if (ew == 32)
            return true;
        if (48 <= ew && ew <= 57)
            return true;
        if (65 <= ew && ew <= 90)
            return true;
        if (97 <= ew && ew <= 122)
            return true;
        return false;
    });

    $(function () {
        var counterLabel = @json(__('admin.students.validation.characters'));
        $('.createStudentModal input[name="first_name"], .createStudentModal input[name="last_name"], .createStudentModal input[name="first_name_en"], .createStudentModal input[name="last_name_en"], .createStudentModal input[name="father_name"], .createStudentModal input[name="mother_name"], .createStudentModal input[name="address"]').each(function () {
            var $input = $(this);
            var $counter = $('<small class="student-field-counter"></small>');
            var limit = $input.attr('maxlength');
            $input.after($counter);
            var updateCounter = function () {
                $counter.text(counterLabel + ': ' + $input.val().length + ' / ' + limit);
            };
            $input.on('input', updateCounter);
            updateCounter();
        });

        var oldCountry = @json(old('country'));
        if (oldCountry) $('#country').val(oldCountry);

        if ($('#classes').val()) $('#classes').trigger('change');
    });
</script>


<script>
(function () {
    var selected = {};
    var roomsUrl = @json(url('SMT/admin/students/bulk-transfer/rooms'));
    var messages = {
        choose: @json(html_entity_decode(__('student_transfer.ui.validation'))),
        count: @json(html_entity_decode(__('student_transfer.ui.count'))),
        review: @json(html_entity_decode(__('student_transfer.ui.review'))),
        confirm: @json(html_entity_decode(__('student_transfer.ui.confirm'))),
        loading: @json(html_entity_decode(__('student_transfer.ui.loading'))),
        noSections: @json(html_entity_decode(__('student_transfer.ui.no_sections'))),
        loadFailed: @json(html_entity_decode(__('student_transfer.ui.load_failed')))
    };

    function checkedBoxes() {
        return $('.bulk-transfer-student:checked');
    }

    function updateCount() {
        var count = checkedBoxes().length;
        $('#bulk-transfer-count').text(messages.count.replace(':visible', $('.bulk-transfer-student').length).replace(':selected', count));
        $('#bulk-transfer-open').prop('disabled', count === 0);
        $('#bulk-transfer-select-all').prop('checked', $('.bulk-transfer-student').length > 0 && $('.bulk-transfer-student').length === count);
    }

    function selectVisible(checked) {
        $('.bulk-transfer-student').prop('checked', checked);
        updateCount();
    }

    $(function () {
        $(document).on('change', '.bulk-transfer-student', updateCount);
        $('#bulk-transfer-select-visible, #bulk-transfer-select-all').on('change', function () {
            selectVisible(this.checked);
        });
        $('#table_xx').on('draw.dt', updateCount);

        $(document).on('click', '#bulk-transfer-open', function () {
            var count = checkedBoxes().length;
            if (!count) return;
            $('#bulk-transfer-review').text(messages.review.replace(':count', count));
            $('#bulk-transfer-target-class').val('');
            $('#bulk-transfer-target-room').prop('disabled', true).html('<option value="">' + @json(html_entity_decode(__('student_transfer.ui.choose_section'))) + '</option>');
            $('#bulk-transfer-room-message').text('');
            $('#bulk-transfer-submit').prop('disabled', true);
            $('#bulkStudentTransferModal').modal('show');
        });

        $('#bulk-transfer-target-class').on('change', function () {
            var classId = this.value;
            var $room = $('#bulk-transfer-target-room');
            var $message = $('#bulk-transfer-room-message');
            $room.prop('disabled', true).html('<option value="">' + messages.loading + '</option>');
            $('#bulk-transfer-submit').prop('disabled', true);
            $message.text('');
            if (!classId) return;
            $.get(roomsUrl + '/' + encodeURIComponent(classId))
                .done(function (rooms) {
                    $room.empty().append('<option value="">' + @json(html_entity_decode(__('student_transfer.ui.choose_section'))) + '</option>');
                    if (!rooms || !rooms.length) {
                        $message.text(messages.noSections);
                        return;
                    }
                    $.each(rooms, function (_, room) {
                        $room.append($('<option>', { value: room.id, text: room.name }));
                    });
                    $room.prop('disabled', false);
                })
                .fail(function () {
                    $room.html('<option value="">' + @json(html_entity_decode(__('student_transfer.ui.choose_section'))) + '</option>');
                    $message.text(messages.loadFailed);
                });
        });

        $('#bulk-transfer-target-room').on('change', function () {
            $('#bulk-transfer-submit').prop('disabled', !this.value);
        });

        $(document).on('submit', '#bulk-student-transfer-form', function (event) {
            var $form = $(this);
            var boxes = checkedBoxes();
            if (!boxes.length || !$('#bulk-transfer-target-class').val() || !$('#bulk-transfer-target-room').val()) {
                event.preventDefault();
                window.alert(messages.choose);
                return;
            }
            if (!window.confirm(messages.confirm.replace(':count', boxes.length))) {
                event.preventDefault();
                return;
            }
            $form.find('input[name="student_ids[]"]').remove();
            boxes.each(function () {
                $('<input>', { type: 'hidden', name: 'student_ids[]', value: $(this).data('student-id') }).appendTo($form);
            });
            $('#bulk-transfer-submit').prop('disabled', true);
        });

        updateCount();
    });
}());
</script>

<script src="{{ asset('assets/admin/js/student-delete.js') }}?v=20261106"></script>
@if($errors->any() && old('student_delete_form'))
<script>
    $(function () {
        $('#h4_text').text('تأكيد حذف الطالب رقم ' + $('#delete_class_id').val());
        $('#delete_class').modal('show');
    });
</script>
@endif
@if($errors->any() && old('student_create_form'))
<script>
    $(function () {
        $('.createStudentModal').modal('show');
    });
</script>
@endif


@endsection
