-- Everything a new company starts with: the tables, and the rows of Laravel's seeders. Made by pg_dump from a company with every module that Laravel set up, without its first account.
-- Make it again after every change of the database: docs/DATABASE_MIGRATION.md says how. The server refuses to use one that is older than its own database.

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

CREATE FUNCTION public.check_posted_entry() RETURNS trigger
    LANGUAGE plpgsql SET search_path TO public
    AS $$
declare
    entry bigint;
    debit numeric;
    credit numeric;
    n int;
begin
    if tg_table_name = 'journal_entries' then entry := new.id;
    elsif tg_op = 'DELETE' then entry := old.journal_entry_id;
    else entry := new.journal_entry_id;
    end if;
    if not exists (select 1 from journal_entries where id = entry and status = 'posted') then return null; end if;
    select coalesce(sum(debit_amount), 0), coalesce(sum(credit_amount), 0), count(*) into debit, credit, n from journal_entry_lines where journal_entry_id = entry;
    if n = 0 or debit <> credit then
        raise exception 'posted entry % is not balanced: % debit, % credit', entry, debit, credit using errcode = 'check_violation';
    end if;
    return null;
end $$;

SET default_tablespace = '';

SET default_table_access_method = heap;

CREATE TABLE public.account_analyses (
    id bigint NOT NULL,
    tenant_id bigint,
    account_id bigint NOT NULL,
    parent_id bigint,
    name character varying(150) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.account_analyses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.account_analyses_id_seq OWNED BY public.account_analyses.id;

CREATE TABLE public.account_balances (
    id bigint NOT NULL,
    account_id bigint NOT NULL,
    fiscal_period_id bigint NOT NULL,
    debit_balance numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    credit_balance numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    net_balance numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.account_balances_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.account_balances_id_seq OWNED BY public.account_balances.id;

CREATE TABLE public.ai_brain_alerts (
    id bigint NOT NULL,
    category character varying(64) NOT NULL,
    severity character varying(32) NOT NULL,
    title character varying(255) NOT NULL,
    message text,
    meta json,
    source character varying(128),
    resolved_at timestamp(0) without time zone,
    resolved_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.ai_brain_alerts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.ai_brain_alerts_id_seq OWNED BY public.ai_brain_alerts.id;

CREATE TABLE public.api_refresh_tokens (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    personal_access_token_id bigint,
    token_hash character varying(64) NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    revoked_at timestamp(0) without time zone,
    last_used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.api_refresh_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.api_refresh_tokens_id_seq OWNED BY public.api_refresh_tokens.id;

CREATE TABLE public.appreciations (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    award_type_id bigint NOT NULL,
    award_name character varying(255) NOT NULL,
    description text,
    value numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    award_date date NOT NULL,
    awarded_by bigint NOT NULL,
    achievement character varying(255),
    notes text,
    certificate_path character varying(255),
    is_public boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.appreciations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.appreciations_id_seq OWNED BY public.appreciations.id;

CREATE TABLE public.article_leads (
    id bigint NOT NULL,
    resource_article_id bigint NOT NULL,
    name character varying(180) NOT NULL,
    email character varying(255),
    phone character varying(30) NOT NULL,
    message text,
    source_url character varying(500),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.article_leads_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.article_leads_id_seq OWNED BY public.article_leads.id;

CREATE TABLE public.asset_additions (
    id bigint NOT NULL,
    asset_id bigint NOT NULL,
    added_on date NOT NULL,
    amount numeric(15,2) NOT NULL,
    description character varying(255) NOT NULL,
    user_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.asset_additions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.asset_additions_id_seq OWNED BY public.asset_additions.id;

CREATE TABLE public.asset_custody_logs (
    id bigint NOT NULL,
    asset_id bigint NOT NULL,
    user_id bigint,
    performed_by bigint,
    action character varying(20) NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.asset_custody_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.asset_custody_logs_id_seq OWNED BY public.asset_custody_logs.id;

CREATE TABLE public.asset_depreciations (
    id bigint NOT NULL,
    asset_id bigint NOT NULL,
    period character varying(7) NOT NULL,
    amount numeric(15,2) NOT NULL,
    journal_entry_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.asset_depreciations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.asset_depreciations_id_seq OWNED BY public.asset_depreciations.id;

CREATE TABLE public.assets (
    id bigint NOT NULL,
    inventory_item_id bigint NOT NULL,
    asset_tag character varying(255),
    serial_number character varying(255),
    condition character varying(255) DEFAULT 'new'::character varying NOT NULL,
    status character varying(255) DEFAULT 'available'::character varying NOT NULL,
    assigned_to bigint,
    assigned_at timestamp(0) without time zone,
    location text,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    purchase_price numeric(15,2),
    scrap_value numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    depreciation_method character varying(20),
    useful_life_months integer,
    depreciation_start_date date,
    place character varying(30),
    CONSTRAINT assets_condition_check CHECK (((condition)::text = ANY ((ARRAY['new'::character varying, 'good'::character varying, 'fair'::character varying, 'damaged'::character varying, 'retired'::character varying])::text[]))),
    CONSTRAINT assets_status_check CHECK (((status)::text = ANY ((ARRAY['available'::character varying, 'assigned'::character varying, 'maintenance'::character varying, 'out_of_order'::character varying, 'broken'::character varying, 'retired'::character varying])::text[])))
);

CREATE SEQUENCE public.assets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.assets_id_seq OWNED BY public.assets.id;

CREATE TABLE public.attendance_logs (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    date date NOT NULL,
    check_in_at timestamp(0) without time zone NOT NULL,
    check_out_at timestamp(0) without time zone,
    check_in_lat numeric(10,8),
    check_in_lng numeric(11,8),
    check_out_lat numeric(10,8),
    check_out_lng numeric(11,8),
    work_from character varying(50) DEFAULT 'office'::character varying,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    check_in_accuracy integer,
    check_out_accuracy integer
);

COMMENT ON COLUMN public.attendance_logs.check_in_accuracy IS 'GPS accuracy radius in meters at check-in';

COMMENT ON COLUMN public.attendance_logs.check_out_accuracy IS 'GPS accuracy radius in meters at check-out';

CREATE SEQUENCE public.attendance_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.attendance_logs_id_seq OWNED BY public.attendance_logs.id;

CREATE TABLE public.attendance_requests (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    attendance_id bigint,
    date date NOT NULL,
    requested_check_in time(0) without time zone,
    requested_check_out time(0) without time zone,
    reason text NOT NULL,
    request_type character varying(255) DEFAULT 'correction'::character varying NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejection_reason text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.attendance_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.attendance_requests_id_seq OWNED BY public.attendance_requests.id;

CREATE TABLE public.attendances (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    date date NOT NULL,
    check_in time(0) without time zone,
    check_out time(0) without time zone,
    total_hours integer DEFAULT 0 NOT NULL,
    overtime_minutes integer DEFAULT 0 NOT NULL,
    status character varying(255) DEFAULT 'present'::character varying NOT NULL,
    is_late boolean DEFAULT false NOT NULL,
    late_minutes integer DEFAULT 0 NOT NULL,
    is_early_leave boolean DEFAULT false NOT NULL,
    early_leave_minutes integer DEFAULT 0 NOT NULL,
    work_from character varying(255) DEFAULT 'office'::character varying NOT NULL,
    notes text,
    check_in_ip character varying(255),
    check_out_ip character varying(255),
    check_in_location character varying(255),
    check_out_location character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    check_in_lat numeric(10,8),
    check_in_lng numeric(11,8),
    check_out_lat numeric(10,8),
    check_out_lng numeric(11,8),
    tenant_id bigint,
    locations json
);

CREATE SEQUENCE public.attendances_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.attendances_id_seq OWNED BY public.attendances.id;

CREATE TABLE public.audit_logs (
    id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL,
    action character varying(255) NOT NULL,
    user_id bigint,
    old_values json,
    new_values json,
    description text,
    ip_address character varying(255),
    user_agent character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    user_name character varying(255)
);

CREATE SEQUENCE public.audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.audit_logs_id_seq OWNED BY public.audit_logs.id;

CREATE TABLE public.auth_audit_logs (
    id bigint NOT NULL,
    user_id bigint,
    personal_access_token_id bigint,
    api_refresh_token_id bigint,
    action character varying(64) NOT NULL,
    ip_address character varying(45),
    user_agent_hash character varying(64),
    user_agent_excerpt text,
    metadata json,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    risk_level character varying(16),
    risk_score smallint,
    risk_signals json
);

CREATE SEQUENCE public.auth_audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.auth_audit_logs_id_seq OWNED BY public.auth_audit_logs.id;

CREATE TABLE public.autonomous_system_alerts (
    id bigint NOT NULL,
    severity character varying(32) NOT NULL,
    category character varying(64) NOT NULL,
    title character varying(255) NOT NULL,
    description text,
    context json,
    status character varying(32) DEFAULT 'open'::character varying NOT NULL,
    resolved_at timestamp(0) without time zone,
    resolved_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.autonomous_system_alerts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.autonomous_system_alerts_id_seq OWNED BY public.autonomous_system_alerts.id;

CREATE TABLE public.autonomous_system_config (
    id bigint NOT NULL,
    key character varying(128) NOT NULL,
    value text,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.autonomous_system_config_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.autonomous_system_config_id_seq OWNED BY public.autonomous_system_config.id;

CREATE TABLE public.autonomous_system_insights (
    id bigint NOT NULL,
    type character varying(64) NOT NULL,
    module character varying(64),
    title character varying(255) NOT NULL,
    summary text,
    data json,
    priority character varying(32) DEFAULT 'normal'::character varying NOT NULL,
    generated_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.autonomous_system_insights_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.autonomous_system_insights_id_seq OWNED BY public.autonomous_system_insights.id;

CREATE TABLE public.autonomous_system_metrics (
    id bigint NOT NULL,
    category character varying(64) NOT NULL,
    name character varying(128) NOT NULL,
    value numeric(18,4),
    meta json,
    measured_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.autonomous_system_metrics_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.autonomous_system_metrics_id_seq OWNED BY public.autonomous_system_metrics.id;

CREATE TABLE public.autonomous_system_repair_logs (
    id bigint NOT NULL,
    action character varying(64) NOT NULL,
    target_type character varying(128),
    target_id character varying(128),
    description text,
    before json,
    after json,
    success boolean DEFAULT true NOT NULL,
    triggered_by_alert_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.autonomous_system_repair_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.autonomous_system_repair_logs_id_seq OWNED BY public.autonomous_system_repair_logs.id;

CREATE TABLE public.award_types (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    name_ar character varying(255),
    description text,
    type character varying(255) DEFAULT 'recognition'::character varying NOT NULL,
    default_amount numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    icon character varying(255),
    color character varying(255) DEFAULT '#F59E0B'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.award_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.award_types_id_seq OWNED BY public.award_types.id;

CREATE TABLE public.bank_accounts (
    id bigint NOT NULL,
    account_name character varying(255) NOT NULL,
    bank_name character varying(255) NOT NULL,
    account_number character varying(255) NOT NULL,
    iban character varying(255),
    swift_code character varying(255),
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    balance numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    opening_balance numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    opening_date date NOT NULL,
    closing_date date,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    account_id bigint,
    tenant_id bigint,
    kind character varying(10) DEFAULT 'bank'::character varying NOT NULL,
    branch_id bigint,
    CONSTRAINT bank_accounts_status_check CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'inactive'::character varying, 'closed'::character varying])::text[])))
);

CREATE SEQUENCE public.bank_accounts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.bank_accounts_id_seq OWNED BY public.bank_accounts.id;

CREATE TABLE public.bank_instrument_movements (
    id bigint NOT NULL,
    tenant_id bigint,
    bank_instrument_id bigint NOT NULL,
    type character varying(20) NOT NULL,
    amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    exchange_rate numeric(12,4) DEFAULT '1'::numeric NOT NULL,
    due_date date NOT NULL,
    posted_on date,
    bank_account_id bigint,
    notes character varying(500),
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    account_id bigint
);

CREATE SEQUENCE public.bank_instrument_movements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.bank_instrument_movements_id_seq OWNED BY public.bank_instrument_movements.id;

CREATE TABLE public.bank_instruments (
    id bigint NOT NULL,
    tenant_id bigint,
    kind character varying(10) NOT NULL,
    type character varying(20) NOT NULL,
    number character varying(100) NOT NULL,
    bank_name character varying(255) NOT NULL,
    bank_account_id bigint,
    beneficiary character varying(255),
    supplier_id bigint,
    project_id bigint,
    amount numeric(15,2) NOT NULL,
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    exchange_rate numeric(12,4) DEFAULT '1'::numeric NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    due_date date,
    status character varying(15) NOT NULL,
    documents json,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    bank_contact character varying(255)
);

CREATE SEQUENCE public.bank_instruments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.bank_instruments_id_seq OWNED BY public.bank_instruments.id;

CREATE TABLE public.bank_statement_lines (
    id bigint NOT NULL,
    reconciliation_id bigint NOT NULL,
    line_date date NOT NULL,
    description character varying(500),
    reference character varying(100),
    amount numeric(15,2) NOT NULL,
    journal_entry_line_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.bank_statement_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.bank_statement_lines_id_seq OWNED BY public.bank_statement_lines.id;

CREATE TABLE public.blog_section_settings (
    id bigint NOT NULL,
    is_visible boolean DEFAULT true NOT NULL,
    section_label character varying(120) DEFAULT 'المقالات'::character varying NOT NULL,
    section_description character varying(500),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.blog_section_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.blog_section_settings_id_seq OWNED BY public.blog_section_settings.id;

CREATE TABLE public.branches (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    code character varying(255),
    description text,
    address character varying(255),
    phone character varying(255),
    email character varying(255),
    manager_name character varying(255),
    manager_id bigint,
    is_active boolean DEFAULT true NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.branches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.branches_id_seq OWNED BY public.branches.id;

CREATE TABLE public.budgets (
    id bigint NOT NULL,
    tenant_id bigint,
    type character varying(20) NOT NULL,
    year smallint NOT NULL,
    quarter smallint,
    project_id bigint,
    account_id bigint,
    amount numeric(15,2) NOT NULL,
    variance_reason text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.budgets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.budgets_id_seq OWNED BY public.budgets.id;

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration integer NOT NULL
);

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration integer NOT NULL
);

CREATE TABLE public.calendar_events (
    id bigint NOT NULL,
    title character varying(255) NOT NULL,
    description text,
    type character varying(255) DEFAULT 'meeting'::character varying NOT NULL,
    start_date timestamp(0) without time zone NOT NULL,
    end_date timestamp(0) without time zone NOT NULL,
    color character varying(255) DEFAULT '#997B1B'::character varying NOT NULL,
    all_day boolean DEFAULT false NOT NULL,
    location character varying(255),
    user_id bigint,
    attendees json,
    notes text,
    is_recurring boolean DEFAULT false NOT NULL,
    recurrence_pattern character varying(255),
    recurrence_end_date date,
    is_public boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    client_document_id bigint,
    meeting_type character varying(50),
    CONSTRAINT calendar_events_type_check CHECK (((type)::text = ANY ((ARRAY['meeting'::character varying, 'project'::character varying, 'task'::character varying, 'reminder'::character varying, 'holiday'::character varying, 'other'::character varying])::text[])))
);

CREATE SEQUENCE public.calendar_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.calendar_events_id_seq OWNED BY public.calendar_events.id;

CREATE TABLE public.cash_transfers (
    id bigint NOT NULL,
    tenant_id bigint,
    from_bank_account_id bigint,
    to_bank_account_id bigint,
    amount numeric(15,2) NOT NULL,
    transfer_date date NOT NULL,
    reference character varying(100),
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    project_id bigint,
    cost_center_id bigint
);

CREATE SEQUENCE public.cash_transfers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.cash_transfers_id_seq OWNED BY public.cash_transfers.id;

CREATE TABLE public.chart_of_accounts (
    id bigint NOT NULL,
    account_code character varying(20) NOT NULL,
    account_name character varying(255) NOT NULL,
    account_type character varying(255) NOT NULL,
    parent_account_id bigint,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    level integer DEFAULT 1 NOT NULL,
    full_path character varying(255),
    opening_balance numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    current_balance numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    normal_balance character varying(255),
    category character varying(255),
    tenant_id bigint,
    accepts_costs boolean DEFAULT false NOT NULL,
    activity_type character varying(20) DEFAULT 'operating'::character varying NOT NULL,
    cost_center_policy character varying(20) DEFAULT 'optional'::character varying NOT NULL,
    analysis_type character varying(20) DEFAULT 'general'::character varying NOT NULL,
    statement_impact character varying(30),
    activity_type_other character varying(100),
    system_key character varying(40),
    branch_id bigint,
    deleted_at timestamp(0) without time zone,
    CONSTRAINT chart_of_accounts_account_type_check CHECK (((account_type)::text = ANY ((ARRAY['assets'::character varying, 'liabilities'::character varying, 'equity'::character varying, 'revenue'::character varying, 'expenses'::character varying])::text[]))),
    CONSTRAINT chart_of_accounts_normal_balance_check CHECK (((normal_balance)::text = ANY ((ARRAY['Debit'::character varying, 'Credit'::character varying])::text[])))
);

CREATE SEQUENCE public.chart_of_accounts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.chart_of_accounts_id_seq OWNED BY public.chart_of_accounts.id;

CREATE TABLE public.cheques (
    id bigint NOT NULL,
    tenant_id bigint,
    direction character varying(10) NOT NULL,
    number character varying(50) NOT NULL,
    bank_name character varying(255),
    bank_account_id bigint,
    amount numeric(15,2) NOT NULL,
    issue_date date NOT NULL,
    due_date date NOT NULL,
    status character varying(15) NOT NULL,
    client_id bigint,
    invoice_id bigint,
    supplier_id bigint,
    party_name character varying(255),
    account_id bigint,
    payment_id bigint,
    supplier_payment_id bigint,
    settled_at date,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    project_id bigint,
    cost_center_id bigint
);

CREATE SEQUENCE public.cheques_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.cheques_id_seq OWNED BY public.cheques.id;

CREATE TABLE public.client_activities (
    id bigint NOT NULL,
    client_id bigint NOT NULL,
    user_id bigint,
    action character varying(100) NOT NULL,
    subject_type character varying(100),
    subject_id bigint,
    description text NOT NULL,
    old_value text,
    new_value text,
    created_at timestamp(0) without time zone NOT NULL,
    tenant_id bigint
);

CREATE SEQUENCE public.client_activities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_activities_id_seq OWNED BY public.client_activities.id;

CREATE TABLE public.client_assignments (
    id bigint NOT NULL,
    tenant_id bigint,
    client_id bigint NOT NULL,
    stage character varying(20) NOT NULL,
    user_id bigint,
    assigned_at timestamp(0) without time zone NOT NULL,
    completed_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.client_assignments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_assignments_id_seq OWNED BY public.client_assignments.id;

CREATE TABLE public.client_boq_items (
    id bigint NOT NULL,
    client_boq_id bigint NOT NULL,
    group_no integer NOT NULL,
    group_name character varying(255) NOT NULL,
    code character varying(255),
    description text NOT NULL,
    unit character varying(30) NOT NULL,
    qty numeric(14,3) NOT NULL,
    unit_price numeric(14,2) NOT NULL,
    sort integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    sub_statement character varying(255),
    notes text,
    extra json
);

CREATE SEQUENCE public.client_boq_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_boq_items_id_seq OWNED BY public.client_boq_items.id;

CREATE TABLE public.client_boqs (
    id bigint NOT NULL,
    tenant_id bigint,
    client_id bigint NOT NULL,
    number character varying(255),
    issued_at date,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    admin_pct numeric(5,2) DEFAULT '10'::numeric NOT NULL,
    vat_pct numeric(5,2) DEFAULT '14'::numeric NOT NULL,
    discount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    supervision_pct numeric(5,2),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.client_boqs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_boqs_id_seq OWNED BY public.client_boqs.id;

CREATE TABLE public.client_documents (
    id bigint NOT NULL,
    client_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    filename character varying(255) NOT NULL,
    original_filename character varying(255) NOT NULL,
    file_path character varying(500) NOT NULL,
    file_size bigint NOT NULL,
    mime_type character varying(100) NOT NULL,
    file_type character varying(50),
    uploaded_by bigint NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    renew_at date,
    renewal_title character varying(255),
    renewal_description text,
    renewal_week_before_notified_at timestamp(0) without time zone,
    renewal_due_notified_at timestamp(0) without time zone,
    calendar_event_id bigint,
    review_status character varying(20),
    review_note text,
    reviewed_by bigint,
    reviewed_at timestamp(0) without time zone
);

CREATE SEQUENCE public.client_documents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_documents_id_seq OWNED BY public.client_documents.id;

CREATE TABLE public.client_file_invoice_payments (
    id bigint NOT NULL,
    client_file_invoice_id bigint NOT NULL,
    client_file_id bigint NOT NULL,
    payment_number character varying(255) NOT NULL,
    amount numeric(12,2) NOT NULL,
    payment_date date NOT NULL,
    payment_method character varying(30) DEFAULT 'cash'::character varying NOT NULL,
    reference_number character varying(255),
    notes text,
    created_by bigint,
    tenant_id bigint,
    journal_entry_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    custody_id bigint,
    cost_center_id bigint,
    bank_account_id bigint
);

COMMENT ON COLUMN public.client_file_invoice_payments.payment_number IS 'رقم الدفعة';

COMMENT ON COLUMN public.client_file_invoice_payments.amount IS 'مبلغ الدفعة';

COMMENT ON COLUMN public.client_file_invoice_payments.reference_number IS 'رقم مرجعي / شيك / تحويل';

COMMENT ON COLUMN public.client_file_invoice_payments.journal_entry_id IS 'قيد محاسبي مرتبط بهذه الدفعة';

CREATE SEQUENCE public.client_file_invoice_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_file_invoice_payments_id_seq OWNED BY public.client_file_invoice_payments.id;

CREATE TABLE public.client_file_invoices (
    id bigint NOT NULL,
    client_file_id bigint NOT NULL,
    invoice_number character varying(255) NOT NULL,
    fees_total numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    honorarium_total numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    total_amount numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    invoice_date date,
    due_date date,
    notes text,
    created_by bigint,
    tenant_id bigint,
    sent_at timestamp(0) without time zone,
    paid_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    paid_amount numeric(12,2) DEFAULT '0'::numeric NOT NULL
);

COMMENT ON COLUMN public.client_file_invoices.invoice_number IS 'رقم الفاتورة';

COMMENT ON COLUMN public.client_file_invoices.fees_total IS 'إجمالي الرسوم من مصروفات العهدة';

COMMENT ON COLUMN public.client_file_invoices.honorarium_total IS 'إجمالي الأتعاب (الربح)';

COMMENT ON COLUMN public.client_file_invoices.total_amount IS 'إجمالي الفاتورة = رسوم + أتعاب';

COMMENT ON COLUMN public.client_file_invoices.paid_amount IS 'إجمالي المبالغ المحصّلة على هذه الفاتورة';

CREATE SEQUENCE public.client_file_invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_file_invoices_id_seq OWNED BY public.client_file_invoices.id;

CREATE TABLE public.client_files (
    id bigint NOT NULL,
    file_number character varying(255) NOT NULL,
    client_id bigint,
    legal_entity character varying(32),
    ats character varying(100),
    period character varying(64),
    work_code character varying(64),
    qm character varying(64),
    activity character varying(255),
    client_phone character varying(255),
    phone_number character varying(255),
    funder_name character varying(255),
    funder_address text,
    mailing_address text,
    declaration_signature character varying(255),
    card_number character varying(255),
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    honorarium_amount numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    honorarium_set_by character varying(255),
    honorarium_set_at timestamp(0) without time zone,
    honorarium_set_by_user_id bigint,
    honorarium_notes text,
    renewal_date date,
    renewal_title character varying(255),
    renewal_notes text,
    renewal_calendar_event_id bigint,
    renewal_week_before_notified_at timestamp(0) without time zone,
    renewal_due_notified_at timestamp(0) without time zone,
    branch_id bigint
);

COMMENT ON COLUMN public.client_files.file_number IS 'رقم الملف';

COMMENT ON COLUMN public.client_files.legal_entity IS 'الكيان القانونى: جمعيه، شركه، فردي';

COMMENT ON COLUMN public.client_files.ats IS 'ا.ت.ص';

COMMENT ON COLUMN public.client_files.period IS 'ق 6-2025 / الفترة';

COMMENT ON COLUMN public.client_files.work_code IS 'ك.عمل';

COMMENT ON COLUMN public.client_files.qm IS 'ق.م';

COMMENT ON COLUMN public.client_files.activity IS 'النشاط';

COMMENT ON COLUMN public.client_files.client_phone IS 'تليفون العميل';

COMMENT ON COLUMN public.client_files.phone_number IS 'رقم تليفون';

COMMENT ON COLUMN public.client_files.funder_name IS 'اسم الممول';

COMMENT ON COLUMN public.client_files.funder_address IS 'عنوان الممول';

COMMENT ON COLUMN public.client_files.mailing_address IS 'عنوان المراسلات';

COMMENT ON COLUMN public.client_files.declaration_signature IS 'توقيع الاقرار';

COMMENT ON COLUMN public.client_files.card_number IS 'رقم البطاقة';

COMMENT ON COLUMN public.client_files.honorarium_amount IS 'الأتعاب: الربح الذي يحدده السوبر أدمن أو المخوّل';

COMMENT ON COLUMN public.client_files.honorarium_set_by IS 'من حدّد الأتعاب';

COMMENT ON COLUMN public.client_files.renewal_date IS 'تاريخ تجديد الملف';

COMMENT ON COLUMN public.client_files.renewal_title IS 'عنوان التذكير في التقويم';

COMMENT ON COLUMN public.client_files.renewal_notes IS 'ملاحظات التجديد';

COMMENT ON COLUMN public.client_files.renewal_calendar_event_id IS 'معرّف حدث التقويم المرتبط';

COMMENT ON COLUMN public.client_files.renewal_week_before_notified_at IS 'وقت إرسال إشعار «قبل أسبوع»';

COMMENT ON COLUMN public.client_files.renewal_due_notified_at IS 'وقت إرسال إشعار «يوم الاستحقاق»';

CREATE SEQUENCE public.client_files_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_files_id_seq OWNED BY public.client_files.id;

CREATE TABLE public.client_helpers (
    client_id bigint NOT NULL,
    user_id bigint NOT NULL
);

CREATE TABLE public.client_journey_stages (
    id bigint NOT NULL,
    tenant_id bigint,
    client_id bigint NOT NULL,
    stage character varying(30) NOT NULL,
    completed_at date,
    note text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.client_journey_stages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_journey_stages_id_seq OWNED BY public.client_journey_stages.id;

CREATE TABLE public.client_material_returns (
    id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    client_id bigint NOT NULL,
    client_material_id bigint,
    name character varying(255) NOT NULL,
    unit character varying(50) NOT NULL,
    type character varying(20) NOT NULL,
    quantity integer NOT NULL,
    warehouse_id bigint,
    user_id bigint,
    note character varying(1000),
    request_qty integer DEFAULT 0 NOT NULL,
    available_cut numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    unlinked_supply_order_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    project_id bigint
);

CREATE SEQUENCE public.client_material_returns_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_material_returns_id_seq OWNED BY public.client_material_returns.id;

CREATE TABLE public.client_materials (
    id bigint NOT NULL,
    tenant_id bigint,
    client_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    spec character varying(255),
    quantity numeric(12,2) NOT NULL,
    unit character varying(30) NOT NULL,
    availability character varying(255) DEFAULT 'available'::character varying NOT NULL,
    available_qty numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    supply_order_id bigint,
    note text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    reserved_qty integer DEFAULT 0 NOT NULL,
    warehouse_id bigint,
    ordered_qty numeric(12,2),
    delivered_qty integer DEFAULT 0 NOT NULL,
    project_id bigint,
    CONSTRAINT client_materials_availability_check CHECK (((availability)::text = ANY ((ARRAY['available'::character varying, 'partial'::character varying, 'unavailable'::character varying])::text[])))
);

CREATE SEQUENCE public.client_materials_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.client_materials_id_seq OWNED BY public.client_materials.id;

CREATE TABLE public.clients (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    company character varying(255),
    activity_type character varying(255),
    email character varying(255),
    phone character varying(255),
    address text,
    website character varying(255),
    tax_number character varying(255),
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    follow_up_at timestamp(0) without time zone,
    sort_order integer DEFAULT 0 NOT NULL,
    branch_id bigint,
    lead_status_id bigint,
    is_qualified boolean DEFAULT false NOT NULL,
    qualified_at timestamp(0) without time zone,
    qualified_by bigint,
    assigned_to bigint,
    source character varying(50),
    project_names json,
    loss_reason text,
    priority character varying(50),
    lead_sub_status_id bigint,
    whatsapp character varying(20),
    facebook character varying(255),
    instagram character varying(255),
    unit_type character varying(255),
    unit_location character varying(255),
    unit_finishing character varying(255),
    unit_area text,
    visit_location character varying(2048),
    custom_fields json,
    stage_overrides json,
    CONSTRAINT clients_status_check CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'inactive'::character varying, 'pending'::character varying, 'prospect'::character varying])::text[])))
);

CREATE SEQUENCE public.clients_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.clients_id_seq OWNED BY public.clients.id;

CREATE TABLE public.contract_attachments (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    filename character varying(255) NOT NULL,
    original_filename character varying(255) NOT NULL,
    file_path character varying(500) NOT NULL,
    file_size bigint NOT NULL,
    mime_type character varying(100) NOT NULL,
    uploaded_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.contract_attachments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.contract_attachments_id_seq OWNED BY public.contract_attachments.id;

CREATE TABLE public.contract_payment_schedules (
    id bigint NOT NULL,
    tenant_id bigint,
    contract_id bigint NOT NULL,
    title character varying(255) NOT NULL,
    percentage numeric(8,4),
    amount numeric(15,2),
    due_date date,
    milestone character varying(255),
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.contract_payment_schedules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.contract_payment_schedules_id_seq OWNED BY public.contract_payment_schedules.id;

CREATE TABLE public.contracts (
    id bigint NOT NULL,
    contract_number character varying(255),
    subject character varying(255) NOT NULL,
    client_id bigint,
    type character varying(255) DEFAULT 'service'::character varying NOT NULL,
    value numeric(12,2),
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    start_date date,
    end_date date,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    description text,
    terms text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    title character varying(500),
    location_link character varying(1000),
    party_type character varying(20),
    party_id bigint,
    party_name character varying(500),
    tenant_id bigint,
    location_type character varying(20),
    location_id bigint,
    price_quote_id bigint,
    execution_type character varying(255),
    fee_percent numeric(5,2),
    project_id bigint,
    boq_document json,
    CONSTRAINT contracts_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'active'::character varying, 'completed'::character varying, 'cancelled'::character varying, 'expired'::character varying])::text[]))),
    CONSTRAINT contracts_type_check CHECK (((type)::text = ANY ((ARRAY['service'::character varying, 'maintenance'::character varying, 'consulting'::character varying, 'support'::character varying, 'other'::character varying])::text[])))
);

CREATE SEQUENCE public.contracts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.contracts_id_seq OWNED BY public.contracts.id;

CREATE TABLE public.cost_centers (
    id bigint NOT NULL,
    tenant_id bigint,
    code character varying(50) NOT NULL,
    name character varying(255) NOT NULL,
    project_id bigint,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    sub_statements json,
    expense_types json,
    spend_parties json,
    branch_id bigint,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.cost_centers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.cost_centers_id_seq OWNED BY public.cost_centers.id;

CREATE TABLE public.credit_notes (
    id bigint NOT NULL,
    credit_note_number character varying(255),
    invoice_id bigint,
    client_id bigint,
    client_name character varying(255) NOT NULL,
    invoice_number character varying(255),
    amount numeric(15,2) NOT NULL,
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    issue_date date NOT NULL,
    reason text,
    description text,
    created_by bigint,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejected_at timestamp(0) without time zone,
    rejection_reason text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    exchange_rate numeric(14,6) DEFAULT '1'::numeric NOT NULL,
    CONSTRAINT credit_notes_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'pending'::character varying, 'approved'::character varying, 'rejected'::character varying, 'applied'::character varying])::text[])))
);

CREATE SEQUENCE public.credit_notes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.credit_notes_id_seq OWNED BY public.credit_notes.id;

CREATE TABLE public.crm_auto_assignments (
    id bigint NOT NULL,
    tenant_id bigint,
    enabled boolean DEFAULT false NOT NULL,
    team_ids json,
    user_ids json,
    turn bigint DEFAULT '0'::bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.crm_auto_assignments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.crm_auto_assignments_id_seq OWNED BY public.crm_auto_assignments.id;

CREATE TABLE public.crm_options (
    id bigint NOT NULL,
    tenant_id bigint,
    type character varying(30) NOT NULL,
    name character varying(50) NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.crm_options_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.crm_options_id_seq OWNED BY public.crm_options.id;

CREATE TABLE public.crm_team_user (
    crm_team_id bigint NOT NULL,
    user_id bigint NOT NULL
);

CREATE TABLE public.crm_teams (
    id bigint NOT NULL,
    tenant_id bigint,
    name character varying(100) NOT NULL,
    leader_id bigint,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.crm_teams_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.crm_teams_id_seq OWNED BY public.crm_teams.id;

CREATE TABLE public.currencies (
    id bigint NOT NULL,
    currency_name character varying(255) NOT NULL,
    currency_code character varying(3) NOT NULL,
    currency_symbol character varying(10),
    currency_logo character varying(255),
    exchange_rate numeric(15,6) DEFAULT '1'::numeric NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.currencies_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.currencies_id_seq OWNED BY public.currencies.id;

CREATE TABLE public.custodies (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    amount numeric(15,2) NOT NULL,
    employee_id bigint NOT NULL,
    branch_id bigint,
    purpose text,
    notes text,
    status character varying(255) DEFAULT 'pending_accountant_approval'::character varying NOT NULL,
    accountant_approved_by bigint,
    accountant_approved_at timestamp(0) without time zone,
    accountant_rejection_reason text,
    admin_approved_by bigint,
    admin_approved_at timestamp(0) without time zone,
    admin_rejection_reason text,
    settled_by_accountant bigint,
    settled_by_manager bigint,
    settled_at timestamp(0) without time zone,
    total_expenses numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    remaining_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    settlement_notes text,
    deduct_from_project boolean DEFAULT false NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    invoice_id bigint,
    company_percentage numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    total_projects_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    total_deducted_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    client_debt_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    client_debt_due_date date,
    client_notified boolean DEFAULT false NOT NULL,
    client_notified_at timestamp(0) without time zone,
    given_at timestamp(0) without time zone,
    renewed_at timestamp(0) without time zone,
    assigned_approver_id bigint,
    tenant_id bigint,
    client_file_id bigint,
    client_id bigint,
    cost_center_id bigint,
    collected_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    payment_method character varying(30),
    bank_account_id bigint,
    CONSTRAINT custodies_status_check CHECK (((status)::text = ANY ((ARRAY['pending_accountant_approval'::character varying, 'pending_admin_approval'::character varying, 'approved'::character varying, 'closed'::character varying, 'settled'::character varying, 'rejected'::character varying])::text[])))
);

COMMENT ON COLUMN public.custodies.given_at IS 'تاريخ ووقت إعطاء العهدة للموظف';

COMMENT ON COLUMN public.custodies.renewed_at IS 'تاريخ ووقت آخر تجديد للعهدة';

CREATE SEQUENCE public.custodies_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.custodies_id_seq OWNED BY public.custodies.id;

CREATE TABLE public.custody_documents (
    id bigint NOT NULL,
    custody_id bigint,
    custody_expense_id bigint,
    type character varying(255) DEFAULT 'invoice'::character varying NOT NULL,
    file_path character varying(255) NOT NULL,
    file_name character varying(255),
    mime_type character varying(255),
    file_size bigint,
    description text,
    uploaded_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.custody_documents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.custody_documents_id_seq OWNED BY public.custody_documents.id;

CREATE TABLE public.custody_expenses (
    id bigint NOT NULL,
    custody_id bigint NOT NULL,
    amount numeric(15,2) NOT NULL,
    description character varying(255) NOT NULL,
    expense_date date NOT NULL,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    type character varying(20) DEFAULT 'expenses'::character varying NOT NULL,
    billed_to_client boolean DEFAULT false NOT NULL,
    invoice_item_index integer,
    documents json,
    expense_category character varying(30) DEFAULT 'other'::character varying NOT NULL,
    tenant_id bigint,
    government_invoice_id bigint,
    cost_center_id bigint,
    payment_method character varying(30),
    status character varying(20) DEFAULT 'approved'::character varying NOT NULL,
    rejection_reason character varying(1000),
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    journal_entry_id bigint,
    account_id bigint,
    analysis_id bigint
);

COMMENT ON COLUMN public.custody_expenses.type IS 'fees=رسوم, expenses=أتعاب/مصروفات';

COMMENT ON COLUMN public.custody_expenses.expense_category IS 'fees=رسوم, transportation=مواصلات, other=أخرى';

CREATE SEQUENCE public.custody_expenses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.custody_expenses_id_seq OWNED BY public.custody_expenses.id;

CREATE TABLE public.custody_renewals (
    id bigint NOT NULL,
    custody_id bigint NOT NULL,
    renewed_at timestamp(0) without time zone NOT NULL,
    amount_added numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    renewed_by bigint,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

COMMENT ON COLUMN public.custody_renewals.amount_added IS 'المبلغ المضاف عند التجديد إن وُجد';

CREATE SEQUENCE public.custody_renewals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.custody_renewals_id_seq OWNED BY public.custody_renewals.id;

CREATE TABLE public.daily_work_sites (
    id bigint NOT NULL,
    tenant_id bigint,
    user_id bigint NOT NULL,
    work_site_id bigint NOT NULL,
    date date NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.daily_work_sites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.daily_work_sites_id_seq OWNED BY public.daily_work_sites.id;

CREATE TABLE public.damage_records (
    id bigint NOT NULL,
    tenant_id bigint,
    item_id bigint NOT NULL,
    warehouse_id bigint,
    quantity integer NOT NULL,
    reason character varying(255) NOT NULL,
    notes text,
    requires_approval boolean DEFAULT false NOT NULL,
    approved_at timestamp(0) without time zone,
    approved_by bigint,
    user_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    project_id bigint
);

CREATE SEQUENCE public.damage_records_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.damage_records_id_seq OWNED BY public.damage_records.id;

CREATE TABLE public.dashboard_daily_metrics (
    id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    stat_date date NOT NULL,
    tasks_completed_count integer DEFAULT 0 NOT NULL,
    invoices_created_count integer DEFAULT 0 NOT NULL,
    invoices_total numeric(20,4) DEFAULT '0'::numeric NOT NULL,
    payments_total numeric(20,4) DEFAULT '0'::numeric NOT NULL,
    revenue_sum numeric(20,4) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.dashboard_daily_metrics_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.dashboard_daily_metrics_id_seq OWNED BY public.dashboard_daily_metrics.id;

CREATE TABLE public.dashboard_daily_rollups (
    id bigint NOT NULL,
    tenant_id bigint DEFAULT '0'::bigint NOT NULL,
    client_id bigint DEFAULT '0'::bigint NOT NULL,
    stat_date date NOT NULL,
    invoices_created_count integer DEFAULT 0 NOT NULL,
    invoices_created_total numeric(20,4) DEFAULT '0'::numeric NOT NULL,
    payments_completed_sum numeric(20,4) DEFAULT '0'::numeric NOT NULL,
    computed_at timestamp(0) without time zone
);

CREATE SEQUENCE public.dashboard_daily_rollups_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.dashboard_daily_rollups_id_seq OWNED BY public.dashboard_daily_rollups.id;

CREATE TABLE public.dashboard_event_feed (
    id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    type character varying(32) NOT NULL,
    entity_id bigint NOT NULL,
    client_id bigint,
    payload json NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

CREATE SEQUENCE public.dashboard_event_feed_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.dashboard_event_feed_id_seq OWNED BY public.dashboard_event_feed.id;

CREATE TABLE public.dashboard_snapshots (
    id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    snapshot_hash character(64) NOT NULL,
    payload json NOT NULL,
    computed_at timestamp(0) without time zone NOT NULL,
    dashboard_cache_version integer DEFAULT 0 NOT NULL
);

CREATE SEQUENCE public.dashboard_snapshots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.dashboard_snapshots_id_seq OWNED BY public.dashboard_snapshots.id;

CREATE TABLE public.dashboard_summary_cache (
    id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    cache_key character varying(191) NOT NULL,
    payload json NOT NULL,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.dashboard_summary_cache_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.dashboard_summary_cache_id_seq OWNED BY public.dashboard_summary_cache.id;

CREATE TABLE public.dashboard_user_work_counters (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    projects_total integer DEFAULT 0 NOT NULL,
    projects_planning integer DEFAULT 0 NOT NULL,
    projects_in_progress integer DEFAULT 0 NOT NULL,
    projects_on_hold integer DEFAULT 0 NOT NULL,
    projects_completed integer DEFAULT 0 NOT NULL,
    projects_cancelled integer DEFAULT 0 NOT NULL,
    tasks_total integer DEFAULT 0 NOT NULL,
    tasks_todo integer DEFAULT 0 NOT NULL,
    tasks_in_progress integer DEFAULT 0 NOT NULL,
    tasks_review integer DEFAULT 0 NOT NULL,
    tasks_completed integer DEFAULT 0 NOT NULL,
    tasks_cancelled integer DEFAULT 0 NOT NULL,
    contracts_total integer DEFAULT 0 NOT NULL,
    contracts_draft integer DEFAULT 0 NOT NULL,
    contracts_active integer DEFAULT 0 NOT NULL,
    contracts_completed integer DEFAULT 0 NOT NULL,
    contracts_cancelled integer DEFAULT 0 NOT NULL,
    contracts_expired integer DEFAULT 0 NOT NULL,
    contracts_active_value_sum numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    reconcile_version integer DEFAULT 0 NOT NULL,
    reconciled_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.dashboard_user_work_counters_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.dashboard_user_work_counters_id_seq OWNED BY public.dashboard_user_work_counters.id;

CREATE TABLE public.deals (
    id bigint NOT NULL,
    tenant_id bigint,
    client_id bigint NOT NULL,
    title character varying(255) NOT NULL,
    value numeric(15,2),
    currency character varying(10) DEFAULT 'EGP'::character varying NOT NULL,
    stage character varying(32) DEFAULT 'qualification'::character varying NOT NULL,
    owner_id bigint,
    expected_close_date date,
    price_quote_id bigint,
    contract_id bigint,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.deals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.deals_id_seq OWNED BY public.deals.id;

CREATE TABLE public.departments (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    code character varying(255) NOT NULL,
    description text,
    color character varying(7) DEFAULT '#3B82F6'::character varying NOT NULL,
    icon character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.departments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.departments_id_seq OWNED BY public.departments.id;

CREATE TABLE public.designations (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    name_ar character varying(255),
    description text,
    level character varying(255) DEFAULT 'junior'::character varying NOT NULL,
    parent_id bigint,
    employee_count integer DEFAULT 0 NOT NULL,
    responsibilities json,
    requirements json,
    min_salary numeric(10,2),
    max_salary numeric(10,2),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    role_id bigint
);

CREATE SEQUENCE public.designations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.designations_id_seq OWNED BY public.designations.id;

CREATE TABLE public.employee_documents (
    id bigint NOT NULL,
    tenant_id bigint,
    user_id bigint NOT NULL,
    document_type character varying(50) DEFAULT 'other'::character varying NOT NULL,
    name character varying(255) NOT NULL,
    filename character varying(255) NOT NULL,
    original_filename character varying(255) NOT NULL,
    file_path character varying(500) NOT NULL,
    file_size bigint NOT NULL,
    mime_type character varying(100) NOT NULL,
    uploaded_by bigint NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.employee_documents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.employee_documents_id_seq OWNED BY public.employee_documents.id;

CREATE TABLE public.employee_performance (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    year integer NOT NULL,
    month integer NOT NULL,
    performance_score numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    total_appreciations integer DEFAULT 0 NOT NULL,
    attendance_percentage integer DEFAULT 0 NOT NULL,
    late_count integer DEFAULT 0 NOT NULL,
    leave_days integer DEFAULT 0 NOT NULL,
    manager_feedback text,
    reviewed_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.employee_performance_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.employee_performance_id_seq OWNED BY public.employee_performance.id;

CREATE TABLE public.employee_shifts (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    shift_id bigint NOT NULL,
    effective_from date NOT NULL,
    effective_to date,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.employee_shifts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.employee_shifts_id_seq OWNED BY public.employee_shifts.id;

CREATE TABLE public.erp_brain_alerts (
    id bigint NOT NULL,
    severity character varying(20) NOT NULL,
    category character varying(64) NOT NULL,
    title character varying(255) NOT NULL,
    message text,
    source character varying(64),
    context json,
    action_url character varying(512),
    resolved boolean DEFAULT false NOT NULL,
    resolved_at timestamp(0) without time zone,
    resolved_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.erp_brain_alerts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.erp_brain_alerts_id_seq OWNED BY public.erp_brain_alerts.id;

CREATE TABLE public.erp_brain_audit_runs (
    id bigint NOT NULL,
    type character varying(64) NOT NULL,
    status character varying(20) DEFAULT 'running'::character varying NOT NULL,
    checks_passed integer DEFAULT 0 NOT NULL,
    checks_failed integer DEFAULT 0 NOT NULL,
    issues_fixed integer DEFAULT 0 NOT NULL,
    results json,
    errors json,
    started_at timestamp(0) without time zone NOT NULL,
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.erp_brain_audit_runs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.erp_brain_audit_runs_id_seq OWNED BY public.erp_brain_audit_runs.id;

CREATE TABLE public.erp_brain_health_snapshots (
    id bigint NOT NULL,
    status character varying(20) DEFAULT 'healthy'::character varying NOT NULL,
    api_requests_1h integer DEFAULT 0 NOT NULL,
    api_errors_1h integer DEFAULT 0 NOT NULL,
    slow_queries_1h integer DEFAULT 0 NOT NULL,
    avg_response_ms numeric(10,2),
    db_connection_time_ms numeric(10,2),
    checks json,
    meta json,
    measured_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.erp_brain_health_snapshots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.erp_brain_health_snapshots_id_seq OWNED BY public.erp_brain_health_snapshots.id;

CREATE TABLE public.estimates (
    id bigint NOT NULL,
    estimate_number character varying(255),
    client_id bigint,
    client_name character varying(255) NOT NULL,
    client_email character varying(255),
    client_phone character varying(255),
    client_address text,
    items json,
    subtotal numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    tax_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    tax_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    total numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    currency character varying(10) DEFAULT 'EGP'::character varying NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    estimate_date date NOT NULL,
    expiry_date date,
    description text,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.estimates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.estimates_id_seq OWNED BY public.estimates.id;

CREATE TABLE public.expenses (
    id bigint NOT NULL,
    expense_number character varying(255),
    category character varying(255) NOT NULL,
    description text NOT NULL,
    amount numeric(15,2) NOT NULL,
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    expense_date date NOT NULL,
    receipt_number character varying(255),
    receipt_file character varying(255),
    notes text,
    created_by bigint,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejected_at timestamp(0) without time zone,
    rejection_reason text,
    paid_by bigint,
    paid_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    fiscal_period_id bigint,
    project_id bigint,
    account_id bigint,
    department_id bigint,
    bank_account_id bigint,
    payment_method character varying(30) DEFAULT 'cash'::character varying NOT NULL,
    tenant_id bigint,
    cost_center_id bigint,
    analysis_id bigint,
    supplier_id bigint,
    exchange_rate numeric(14,6) DEFAULT '1'::numeric NOT NULL,
    CONSTRAINT expenses_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'pending'::character varying, 'approved'::character varying, 'rejected'::character varying, 'paid'::character varying])::text[])))
);

CREATE SEQUENCE public.expenses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.expenses_id_seq OWNED BY public.expenses.id;

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;

CREATE TABLE public.fiscal_periods (
    id bigint NOT NULL,
    period_name character varying(255) NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    fiscal_year integer NOT NULL,
    period_number integer NOT NULL,
    status character varying(255) DEFAULT 'Open'::character varying NOT NULL,
    closed_by bigint,
    closed_at timestamp(0) without time zone,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT fiscal_periods_status_check CHECK (((status)::text = ANY ((ARRAY['Open'::character varying, 'Closed'::character varying])::text[])))
);

CREATE SEQUENCE public.fiscal_periods_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.fiscal_periods_id_seq OWNED BY public.fiscal_periods.id;

CREATE TABLE public.forgot_password_requests (
    id bigint NOT NULL,
    email character varying(190) NOT NULL,
    full_name character varying(190),
    phone character varying(40),
    preferred_contact_method character varying(20) DEFAULT 'either'::character varying NOT NULL,
    notes text,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    ip_address character varying(64),
    user_agent character varying(1024),
    reviewed_at timestamp(0) without time zone,
    reviewed_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.forgot_password_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.forgot_password_requests_id_seq OWNED BY public.forgot_password_requests.id;

CREATE TABLE public.government_invoices (
    id bigint NOT NULL,
    invoice_number character varying(255),
    government_entity character varying(255) NOT NULL,
    items json,
    subtotal numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    tax_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    tax_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    total numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    currency character varying(10) DEFAULT 'EGP'::character varying NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    invoice_date date NOT NULL,
    due_date date,
    description text,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    custody_id bigint,
    custody_expense_id bigint,
    employee_id bigint,
    source character varying(20) DEFAULT 'manual'::character varying NOT NULL
);

COMMENT ON COLUMN public.government_invoices.source IS 'مصدر الفاتورة: manual = يدوي, custody = من عهدة موظف';

CREATE SEQUENCE public.government_invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.government_invoices_id_seq OWNED BY public.government_invoices.id;

CREATE TABLE public.inventory_items (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    asset_tag character varying(255),
    serial_number character varying(255),
    description text,
    category character varying(255),
    brand character varying(255),
    model character varying(255),
    purchase_date date,
    purchase_price numeric(10,2),
    warranty_until character varying(255),
    condition character varying(255) DEFAULT 'new'::character varying NOT NULL,
    status character varying(255) DEFAULT 'available'::character varying NOT NULL,
    assigned_to bigint,
    assigned_at timestamp(0) without time zone,
    location character varying(255),
    notes text,
    image character varying(500),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    quantity integer DEFAULT 0 NOT NULL,
    depreciation_rate numeric(5,2),
    tenant_id bigint,
    warehouse_id bigint,
    reserved_quantity integer DEFAULT 0 NOT NULL,
    unit character varying(50),
    is_asset boolean DEFAULT false NOT NULL,
    asset_group character varying(255),
    CONSTRAINT inventory_items_condition_check CHECK (((condition)::text = ANY ((ARRAY['new'::character varying, 'good'::character varying, 'fair'::character varying, 'damaged'::character varying, 'retired'::character varying])::text[]))),
    CONSTRAINT inventory_items_status_check CHECK (((status)::text = ANY ((ARRAY['available'::character varying, 'assigned'::character varying, 'maintenance'::character varying, 'retired'::character varying])::text[])))
);

COMMENT ON COLUMN public.inventory_items.depreciation_rate IS 'نسبة الإهلاك السنوية (نسبة مئوية)';

CREATE SEQUENCE public.inventory_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.inventory_items_id_seq OWNED BY public.inventory_items.id;

CREATE TABLE public.inventory_transactions (
    id bigint NOT NULL,
    item_id bigint NOT NULL,
    transaction_type character varying(255) NOT NULL,
    quantity integer,
    previous_stock integer,
    new_stock integer,
    reference_type character varying(255),
    reference_id bigint,
    assigned_to bigint,
    assigned_from bigint,
    notes text,
    user_id bigint NOT NULL,
    transaction_date timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.inventory_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.inventory_transactions_id_seq OWNED BY public.inventory_transactions.id;

CREATE TABLE public.invoice_attachments (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    filename character varying(255) NOT NULL,
    original_filename character varying(255) NOT NULL,
    file_path character varying(500) NOT NULL,
    file_size bigint NOT NULL,
    mime_type character varying(100) NOT NULL,
    uploaded_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.invoice_attachments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.invoice_attachments_id_seq OWNED BY public.invoice_attachments.id;

CREATE TABLE public.invoices (
    id bigint NOT NULL,
    invoice_number character varying(255),
    client_id bigint,
    client_name character varying(255) NOT NULL,
    client_email character varying(255),
    client_phone character varying(255),
    client_address text,
    items json,
    subtotal numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    tax_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    tax_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    total numeric(15,2) NOT NULL,
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    invoice_date date NOT NULL,
    due_date date,
    paid_date date,
    description text,
    notes text,
    created_by bigint,
    sent_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    fiscal_period_id bigint,
    contract_id bigint,
    project_id bigint,
    tenant_id bigint,
    cost_center_id bigint,
    progress_claim_id bigint,
    is_tax_invoice boolean DEFAULT false NOT NULL,
    client_tax_number character varying(50),
    client_commercial_register character varying(50),
    retention_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    retention_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    seller json,
    exchange_rate numeric(14,6) DEFAULT '1'::numeric NOT NULL,
    CONSTRAINT invoices_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'sent'::character varying, 'paid'::character varying, 'overdue'::character varying, 'cancelled'::character varying, 'partially_paid'::character varying])::text[])))
);

CREATE SEQUENCE public.invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.invoices_id_seq OWNED BY public.invoices.id;

CREATE TABLE public.job_applicant_status_logs (
    id bigint NOT NULL,
    tenant_id bigint,
    applicant_id bigint NOT NULL,
    "from" character varying(20) NOT NULL,
    "to" character varying(20) NOT NULL,
    note text,
    user_id bigint,
    created_at timestamp(0) without time zone
);

CREATE SEQUENCE public.job_applicant_status_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.job_applicant_status_logs_id_seq OWNED BY public.job_applicant_status_logs.id;

CREATE TABLE public.job_applicants (
    id bigint NOT NULL,
    tenant_id bigint,
    job_opening_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    phone character varying(50) NOT NULL,
    email character varying(255),
    cv_path character varying(255),
    notes text,
    status character varying(20) DEFAULT 'new'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    date_of_birth date,
    gender character varying(10),
    marital_status character varying(20),
    experience_years smallint
);

CREATE SEQUENCE public.job_applicants_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.job_applicants_id_seq OWNED BY public.job_applicants.id;

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);

CREATE TABLE public.job_openings (
    id bigint NOT NULL,
    tenant_id bigint,
    title character varying(255) NOT NULL,
    department_id bigint,
    designation_id bigint,
    description text,
    status character varying(20) DEFAULT 'open'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.job_openings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.job_openings_id_seq OWNED BY public.job_openings.id;

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;

CREATE TABLE public.journal_entries (
    id bigint NOT NULL,
    entry_number character varying(50) NOT NULL,
    entry_date date NOT NULL,
    description text NOT NULL,
    narration text,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    total_debit numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    total_credit numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    created_by bigint NOT NULL,
    posted_by bigint,
    posted_at timestamp(0) without time zone,
    reference_type character varying(255),
    reference_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    fiscal_period_id bigint,
    entry_type character varying(255) DEFAULT 'Manual'::character varying NOT NULL,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    tenant_id bigint,
    branch_id bigint,
    CONSTRAINT journal_entries_entry_type_check CHECK (((entry_type)::text = ANY ((ARRAY['Manual'::character varying, 'AutoSales'::character varying, 'AutoPurchase'::character varying, 'AutoPayroll'::character varying, 'AutoExpense'::character varying, 'AutoPayment'::character varying, 'Adjustment'::character varying, 'Closing'::character varying])::text[]))),
    CONSTRAINT journal_entries_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'posted'::character varying])::text[])))
);

CREATE SEQUENCE public.journal_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.journal_entries_id_seq OWNED BY public.journal_entries.id;

CREATE TABLE public.journal_entry_lines (
    id bigint NOT NULL,
    journal_entry_id bigint NOT NULL,
    account_id bigint NOT NULL,
    description text,
    debit_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    credit_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    line_order integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    cost_center_id bigint,
    supplier_id bigint,
    tax_rate numeric(5,2),
    tax_amount numeric(15,2),
    is_tax_line boolean DEFAULT false NOT NULL,
    analysis_id bigint,
    branch_id bigint,
    client_id bigint
);

CREATE SEQUENCE public.journal_entry_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.journal_entry_lines_id_seq OWNED BY public.journal_entry_lines.id;

CREATE TABLE public.kpi_measurements (
    id bigint NOT NULL,
    kpi_id bigint NOT NULL,
    kpi_period_id bigint,
    measured_value numeric(15,2) NOT NULL,
    measured_at date NOT NULL,
    calculation_method character varying(255) DEFAULT 'auto'::character varying NOT NULL,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT kpi_measurements_calculation_method_check CHECK (((calculation_method)::text = ANY ((ARRAY['auto'::character varying, 'manual'::character varying])::text[])))
);

CREATE SEQUENCE public.kpi_measurements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.kpi_measurements_id_seq OWNED BY public.kpi_measurements.id;

CREATE TABLE public.kpi_periods (
    id bigint NOT NULL,
    kpi_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    period_type character varying(255) DEFAULT 'month'::character varying NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    target_value numeric(15,2) NOT NULL,
    "order" integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT kpi_periods_period_type_check CHECK (((period_type)::text = ANY ((ARRAY['day'::character varying, 'week'::character varying, 'month'::character varying, 'quarter'::character varying, 'year'::character varying, 'custom'::character varying])::text[])))
);

CREATE SEQUENCE public.kpi_periods_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.kpi_periods_id_seq OWNED BY public.kpi_periods.id;

CREATE TABLE public.kpi_tasks (
    id bigint NOT NULL,
    kpi_id bigint NOT NULL,
    task_id bigint,
    task_name character varying(255),
    is_completed boolean DEFAULT false NOT NULL,
    completed_at date,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.kpi_tasks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.kpi_tasks_id_seq OWNED BY public.kpi_tasks.id;

CREATE TABLE public.kpis (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    department_id bigint,
    calculation_type character varying(255) DEFAULT 'dynamic'::character varying NOT NULL,
    calculation_rule json,
    target_value numeric(15,2) NOT NULL,
    unit character varying(255) DEFAULT 'percentage'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT kpis_calculation_type_check CHECK (((calculation_type)::text = ANY ((ARRAY['dynamic'::character varying, 'manual'::character varying])::text[])))
);

CREATE SEQUENCE public.kpis_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.kpis_id_seq OWNED BY public.kpis.id;

CREATE TABLE public.landing_about_settings (
    id bigint NOT NULL,
    is_visible boolean DEFAULT true NOT NULL,
    eyebrow character varying(120) DEFAULT 'عن المكتب'::character varying NOT NULL,
    title character varying(200) DEFAULT 'من نحن'::character varying NOT NULL,
    subtitle character varying(300),
    body text,
    cta_label character varying(120),
    cta_href character varying(255),
    visual_brand_label character varying(120),
    highlights json,
    why_eyebrow character varying(120) DEFAULT 'لماذا نحن'::character varying NOT NULL,
    why_title character varying(200) DEFAULT 'لماذا تختارنا'::character varying NOT NULL,
    why_subtitle character varying(400),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    why_is_visible boolean DEFAULT true NOT NULL,
    visual_tagline character varying(160),
    hero_title character varying(200),
    hero_subtitle character varying(500),
    hero_cta_primary_label character varying(120),
    hero_cta_primary_href character varying(255),
    hero_cta_secondary_label character varying(120),
    hero_cta_secondary_href character varying(255),
    services_eyebrow character varying(120),
    services_title character varying(200),
    services_subtitle character varying(400),
    services_cta_label character varying(120),
    process_eyebrow character varying(120),
    process_title character varying(200),
    process_subtitle character varying(400),
    cta_title character varying(200),
    cta_subtitle character varying(400),
    cta_button_label character varying(120),
    cta_button_href character varying(255),
    contact_eyebrow character varying(120),
    contact_title character varying(200),
    contact_subtitle character varying(400),
    contact_form_intro character varying(300),
    sticky_cta_text character varying(200),
    articles_eyebrow character varying(120)
);

CREATE SEQUENCE public.landing_about_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_about_settings_id_seq OWNED BY public.landing_about_settings.id;

CREATE TABLE public.landing_contacts (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255),
    phone character varying(255),
    message text NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.landing_contacts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_contacts_id_seq OWNED BY public.landing_contacts.id;

CREATE TABLE public.landing_feature_items (
    id bigint NOT NULL,
    icon character varying(80) DEFAULT 'tabler-award'::character varying NOT NULL,
    title character varying(200) NOT NULL,
    description character varying(500),
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.landing_feature_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_feature_items_id_seq OWNED BY public.landing_feature_items.id;

CREATE TABLE public.landing_footer_settings (
    id bigint NOT NULL,
    map_enabled boolean DEFAULT true NOT NULL,
    map_height_px smallint DEFAULT '360'::smallint NOT NULL,
    map_embed_url text,
    map_external_url character varying(2048),
    footer_tagline character varying(500),
    footer_intro text,
    heading_about character varying(120),
    heading_services character varying(120),
    heading_quick_links character varying(120),
    heading_contact character varying(120),
    show_vendor_credit boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.landing_footer_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_footer_settings_id_seq OWNED BY public.landing_footer_settings.id;

CREATE TABLE public.landing_process_steps (
    id bigint NOT NULL,
    icon character varying(80) DEFAULT 'tabler-circle-check'::character varying NOT NULL,
    title character varying(200) NOT NULL,
    description character varying(500),
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.landing_process_steps_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_process_steps_id_seq OWNED BY public.landing_process_steps.id;

CREATE TABLE public.landing_stat_section_settings (
    id bigint NOT NULL,
    is_visible boolean DEFAULT true NOT NULL,
    eyebrow character varying(120) DEFAULT 'إنجازاتنا بالأرقام'::character varying NOT NULL,
    heading character varying(200) DEFAULT 'أرقامنا تتحدث'::character varying NOT NULL,
    subheading character varying(500),
    trust_bar_items json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.landing_stat_section_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_stat_section_settings_id_seq OWNED BY public.landing_stat_section_settings.id;

CREATE TABLE public.landing_stats (
    id bigint NOT NULL,
    icon character varying(80) DEFAULT 'tabler-chart-bar'::character varying NOT NULL,
    value_prefix character varying(20) DEFAULT ''::character varying NOT NULL,
    value_number numeric(15,2),
    value_suffix character varying(20) DEFAULT ''::character varying NOT NULL,
    value_static character varying(80),
    title character varying(200) NOT NULL,
    description character varying(500),
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.landing_stats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_stats_id_seq OWNED BY public.landing_stats.id;

CREATE TABLE public.landing_trust_settings (
    id bigint NOT NULL,
    heading character varying(500) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.landing_trust_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_trust_settings_id_seq OWNED BY public.landing_trust_settings.id;

CREATE TABLE public.landing_trusted_partners (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    icon character varying(80) DEFAULT 'tabler-building'::character varying NOT NULL,
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    logo_path character varying(255),
    show_name boolean DEFAULT true NOT NULL
);

CREATE SEQUENCE public.landing_trusted_partners_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.landing_trusted_partners_id_seq OWNED BY public.landing_trusted_partners.id;

CREATE TABLE public.lead_pipelines (
    id bigint NOT NULL,
    tenant_id bigint,
    name character varying(100) NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.lead_pipelines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.lead_pipelines_id_seq OWNED BY public.lead_pipelines.id;

CREATE TABLE public.lead_statuses (
    id bigint NOT NULL,
    tenant_id bigint,
    key character varying(50) NOT NULL,
    name character varying(255) NOT NULL,
    color character varying(30),
    sort_order integer DEFAULT 0 NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    pipeline_id bigint,
    probability smallint DEFAULT '0'::smallint NOT NULL,
    expected_days smallint DEFAULT '0'::smallint NOT NULL,
    name_en character varying(255)
);

CREATE SEQUENCE public.lead_statuses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.lead_statuses_id_seq OWNED BY public.lead_statuses.id;

CREATE TABLE public.lead_sub_statuses (
    id bigint NOT NULL,
    tenant_id bigint,
    lead_status_id bigint NOT NULL,
    name character varying(100) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.lead_sub_statuses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.lead_sub_statuses_id_seq OWNED BY public.lead_sub_statuses.id;

CREATE TABLE public.leave_balances (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    leave_type_id bigint NOT NULL,
    year integer NOT NULL,
    total_allocated integer DEFAULT 0 NOT NULL,
    used integer DEFAULT 0 NOT NULL,
    remaining integer DEFAULT 0 NOT NULL,
    carried_forward integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.leave_balances_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.leave_balances_id_seq OWNED BY public.leave_balances.id;

CREATE TABLE public.leave_types (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    name_ar character varying(255),
    description text,
    max_days_per_year integer DEFAULT 0 NOT NULL,
    is_paid boolean DEFAULT true NOT NULL,
    requires_approval boolean DEFAULT true NOT NULL,
    is_carry_forward boolean DEFAULT false NOT NULL,
    color character varying(255) DEFAULT '#10B981'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    requires_attachment boolean DEFAULT false NOT NULL
);

CREATE SEQUENCE public.leave_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.leave_types_id_seq OWNED BY public.leave_types.id;

CREATE TABLE public.leaves (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    leave_type_id bigint NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    total_days integer NOT NULL,
    reason text,
    attachment character varying(255),
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejection_reason text,
    admin_notes text,
    is_paid boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone,
    tenant_id bigint,
    manager_approved_by bigint,
    manager_approved_at timestamp(0) without time zone,
    replaces_leave_id bigint
);

CREATE SEQUENCE public.leaves_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.leaves_id_seq OWNED BY public.leaves.id;

CREATE TABLE public.liabilities (
    id bigint NOT NULL,
    tenant_id bigint,
    type character varying(20) NOT NULL,
    party character varying(255) NOT NULL,
    description character varying(255) NOT NULL,
    amount numeric(15,2) NOT NULL,
    account_id bigint NOT NULL,
    offset_account_id bigint,
    issue_date date NOT NULL,
    due_date date NOT NULL,
    project_id bigint,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    cost_center_id bigint,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.liabilities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.liabilities_id_seq OWNED BY public.liabilities.id;

CREATE TABLE public.liability_payments (
    id bigint NOT NULL,
    tenant_id bigint,
    liability_id bigint NOT NULL,
    amount numeric(15,2) NOT NULL,
    payment_date date NOT NULL,
    payment_method character varying(30) DEFAULT 'cash'::character varying NOT NULL,
    bank_account_id bigint,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.liability_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.liability_payments_id_seq OWNED BY public.liability_payments.id;

CREATE TABLE public.medical_insurance_plans (
    id bigint NOT NULL,
    tenant_id bigint,
    name character varying(255) NOT NULL,
    monthly_cost numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    employee_share numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.medical_insurance_plans_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.medical_insurance_plans_id_seq OWNED BY public.medical_insurance_plans.id;

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;

CREATE TABLE public.module_settings (
    id bigint NOT NULL,
    key character varying(255) NOT NULL,
    value json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.module_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.module_settings_id_seq OWNED BY public.module_settings.id;

CREATE TABLE public.notifications (
    id uuid NOT NULL,
    type character varying(255) NOT NULL,
    notifiable_type character varying(255) NOT NULL,
    notifiable_id bigint NOT NULL,
    data jsonb NOT NULL,
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE public.observability_error_logs (
    id bigint NOT NULL,
    error_type character varying(128) NOT NULL,
    severity character varying(32) DEFAULT 'error'::character varying NOT NULL,
    message text NOT NULL,
    stack_trace text,
    user_id bigint,
    route character varying(512),
    method character varying(16),
    request_data json,
    ip_address character varying(45),
    user_agent character varying(512),
    resolved boolean DEFAULT false NOT NULL,
    resolved_at timestamp(0) without time zone,
    resolved_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.observability_error_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.observability_error_logs_id_seq OWNED BY public.observability_error_logs.id;

CREATE TABLE public.observability_metrics_snapshots (
    id bigint NOT NULL,
    metric_key character varying(128) NOT NULL,
    value numeric(18,4) NOT NULL,
    unit character varying(32),
    tags json,
    measured_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.observability_metrics_snapshots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.observability_metrics_snapshots_id_seq OWNED BY public.observability_metrics_snapshots.id;

CREATE TABLE public.observability_system_alerts (
    id bigint NOT NULL,
    type character varying(64) NOT NULL,
    severity character varying(32) DEFAULT 'warning'::character varying NOT NULL,
    title character varying(255) NOT NULL,
    message text,
    context json,
    acknowledged boolean DEFAULT false NOT NULL,
    acknowledged_at timestamp(0) without time zone,
    acknowledged_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.observability_system_alerts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.observability_system_alerts_id_seq OWNED BY public.observability_system_alerts.id;

CREATE TABLE public.overtime_requests (
    id bigint NOT NULL,
    tenant_id bigint,
    user_id bigint NOT NULL,
    month smallint NOT NULL,
    year smallint NOT NULL,
    minutes integer NOT NULL,
    hour_rate numeric(10,2) NOT NULL,
    amount numeric(12,2) NOT NULL,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    manager_approved_by bigint,
    manager_approved_at timestamp(0) without time zone,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejection_reason text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.overtime_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.overtime_requests_id_seq OWNED BY public.overtime_requests.id;

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);

CREATE TABLE public.payments (
    id bigint NOT NULL,
    payment_number character varying(255),
    invoice_id bigint,
    client_id bigint,
    client_name character varying(255) NOT NULL,
    invoice_number character varying(255),
    amount numeric(15,2) NOT NULL,
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    payment_method character varying(30) DEFAULT 'bank_transfer'::character varying NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    payment_date date NOT NULL,
    reference_number character varying(255),
    description text,
    notes text,
    created_by bigint,
    processed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    fiscal_period_id bigint,
    bank_account_id bigint,
    tenant_id bigint,
    idempotency_key character varying(128),
    custody_id bigint,
    transaction_id character varying(255),
    cost_center_id bigint,
    is_advance boolean DEFAULT false NOT NULL,
    counter_account_id bigint,
    exchange_rate numeric(14,6) DEFAULT '1'::numeric NOT NULL,
    CONSTRAINT payments_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'processing'::character varying, 'completed'::character varying, 'failed'::character varying, 'cancelled'::character varying, 'refunded'::character varying])::text[])))
);

CREATE SEQUENCE public.payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.payments_id_seq OWNED BY public.payments.id;

CREATE TABLE public.payroll_schema (
    id bigint NOT NULL,
    late_deduction_type character varying(20) DEFAULT 'per_occurrence'::character varying NOT NULL,
    late_deduction_value numeric(10,2) DEFAULT '10'::numeric NOT NULL,
    transport_allowance_default numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    misconduct_deduction_default numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    leave_deduction_daily_ratio numeric(8,4) DEFAULT 0.0333 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    name character varying(255) DEFAULT 'Default'::character varying NOT NULL,
    name_ar character varying(255),
    is_default boolean DEFAULT false NOT NULL,
    bonus_default numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    incentive_items json,
    late_grace_minutes integer DEFAULT 0 NOT NULL,
    late_strict_mode boolean DEFAULT false NOT NULL
);

CREATE SEQUENCE public.payroll_schema_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.payroll_schema_id_seq OWNED BY public.payroll_schema.id;

CREATE TABLE public.penalties (
    id bigint NOT NULL,
    tenant_id bigint,
    user_id bigint NOT NULL,
    penalty_type_id bigint NOT NULL,
    penalty_date date NOT NULL,
    reason text NOT NULL,
    salary_adjustment_request_id bigint,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.penalties_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.penalties_id_seq OWNED BY public.penalties.id;

CREATE TABLE public.penalty_types (
    id bigint NOT NULL,
    tenant_id bigint,
    name character varying(255) NOT NULL,
    default_deduction numeric(12,2),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.penalty_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.penalty_types_id_seq OWNED BY public.penalty_types.id;

CREATE TABLE public.permission_requests (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    type character varying(255) DEFAULT 'leave'::character varying NOT NULL,
    title character varying(255) NOT NULL,
    description text,
    start_date date,
    end_date date,
    start_time time(0) without time zone,
    end_time time(0) without time zone,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejection_reason text,
    admin_notes text,
    attachment character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.permission_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.permission_requests_id_seq OWNED BY public.permission_requests.id;

CREATE TABLE public.permissions (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    name_ar character varying(255),
    slug character varying(255) NOT NULL,
    module character varying(255) NOT NULL,
    description text,
    description_ar text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.permissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.permissions_id_seq OWNED BY public.permissions.id;

CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name text NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY public.personal_access_tokens.id;

CREATE TABLE public.petty_cashes (
    id bigint NOT NULL,
    expense_number character varying(50) NOT NULL,
    expense_date date NOT NULL,
    description character varying(255) NOT NULL,
    amount numeric(10,2) NOT NULL,
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    employee_name character varying(255) NOT NULL,
    category character varying(255),
    receipt_notes text,
    receipt_file character varying(255),
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    created_by bigint NOT NULL,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    reimbursed_by bigint,
    reimbursed_at timestamp(0) without time zone,
    rejection_reason text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    payment_method character varying(30),
    bank_account_id bigint,
    project_id bigint,
    cost_center_id bigint,
    exchange_rate numeric(14,6) DEFAULT '1'::numeric NOT NULL,
    CONSTRAINT petty_cashes_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'approved'::character varying, 'rejected'::character varying, 'reimbursed'::character varying])::text[])))
);

CREATE SEQUENCE public.petty_cashes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.petty_cashes_id_seq OWNED BY public.petty_cashes.id;

CREATE TABLE public.platform_brands (
    id bigint NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    display_name character varying(255),
    display_name_ar character varying(255),
    short_name character varying(255),
    logo_light character varying(255),
    logo_dark character varying(255),
    favicon character varying(255),
    colors json,
    website_title character varying(255),
    website_description text,
    export_prefix character varying(255),
    mobile_app_name character varying(255),
    domain character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.platform_brands_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.platform_brands_id_seq OWNED BY public.platform_brands.id;

CREATE TABLE public.price_quotes (
    id bigint NOT NULL,
    tenant_id bigint,
    quote_number character varying(255),
    client_id bigint,
    client_name character varying(255) NOT NULL,
    client_email character varying(255),
    client_phone character varying(255),
    client_address text,
    columns json,
    items json,
    tax_enabled boolean DEFAULT true NOT NULL,
    tax_mode character varying(20) DEFAULT 'document'::character varying NOT NULL,
    document_tax_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    subtotal numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    tax_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    total numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    currency character varying(10) DEFAULT 'EGP'::character varying NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    quote_date date NOT NULL,
    expiry_date date,
    description text,
    notes text,
    created_by bigint,
    import_source character varying(20),
    import_legacy_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    offer json
);

CREATE SEQUENCE public.price_quotes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.price_quotes_id_seq OWNED BY public.price_quotes.id;

CREATE TABLE public.progress_claims (
    id bigint NOT NULL,
    tenant_id bigint,
    direction character varying(15) NOT NULL,
    number character varying(30) NOT NULL,
    project_id bigint NOT NULL,
    contract_id bigint,
    client_id bigint,
    supplier_id bigint,
    claim_date date NOT NULL,
    due_date date,
    status character varying(15) DEFAULT 'draft'::character varying NOT NULL,
    items json NOT NULL,
    gross numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    retention_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    retention_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    tax_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    tax_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    withholding_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    withholding_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    advance_deduction numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    other_deductions numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    deductions_note character varying(255),
    net numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    retention_released numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_by bigint,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.progress_claims_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.progress_claims_id_seq OWNED BY public.progress_claims.id;

CREATE TABLE public.project_attachments (
    id bigint NOT NULL,
    project_id bigint NOT NULL,
    filename character varying(255) NOT NULL,
    original_filename character varying(255) NOT NULL,
    file_path character varying(500) NOT NULL,
    file_size bigint NOT NULL,
    mime_type character varying(100) NOT NULL,
    uploaded_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    disk character varying(32) DEFAULT 'public'::character varying NOT NULL,
    design_type character varying(30)
);

CREATE SEQUENCE public.project_attachments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.project_attachments_id_seq OWNED BY public.project_attachments.id;

CREATE TABLE public.project_boqs (
    id bigint NOT NULL,
    tenant_id bigint,
    project_id bigint NOT NULL,
    number character varying(60),
    issued_at date,
    admin_pct numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    vat_pct numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    discount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    total numeric(15,2) NOT NULL,
    items json NOT NULL,
    estimated_cost numeric(15,2),
    frozen_by bigint,
    frozen_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.project_boqs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.project_boqs_id_seq OWNED BY public.project_boqs.id;

CREATE TABLE public.project_chat_messages (
    id bigint NOT NULL,
    tenant_id bigint,
    project_id bigint NOT NULL,
    user_id bigint NOT NULL,
    type character varying(32) NOT NULL,
    body text,
    meta json,
    file_path character varying(255),
    original_filename character varying(255),
    mime_type character varying(191),
    file_size bigint,
    edited_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.project_chat_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.project_chat_messages_id_seq OWNED BY public.project_chat_messages.id;

CREATE TABLE public.project_chat_participant_states (
    id bigint NOT NULL,
    tenant_id bigint,
    project_id bigint NOT NULL,
    user_id bigint NOT NULL,
    last_read_message_id bigint,
    last_delivered_message_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.project_chat_participant_states_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.project_chat_participant_states_id_seq OWNED BY public.project_chat_participant_states.id;

CREATE TABLE public.project_design_stages (
    id bigint NOT NULL,
    tenant_id bigint,
    project_id bigint NOT NULL,
    type character varying(30) NOT NULL,
    status character varying(20),
    assignee_id bigint,
    due_date date,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.project_design_stages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.project_design_stages_id_seq OWNED BY public.project_design_stages.id;

CREATE TABLE public.project_user (
    id bigint NOT NULL,
    project_id bigint NOT NULL,
    user_id bigint NOT NULL,
    role character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.project_user_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.project_user_id_seq OWNED BY public.project_user.id;

CREATE TABLE public.projects (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    client_id bigint,
    status character varying(255) DEFAULT 'planning'::character varying NOT NULL,
    progress smallint DEFAULT '0'::smallint NOT NULL,
    hide_progress_from_client boolean DEFAULT false NOT NULL,
    start_date date NOT NULL,
    end_date date,
    budget json,
    currency character varying(3) DEFAULT 'EGP'::character varying NOT NULL,
    project_manager_id bigint,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    consumed_budget_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    tenant_id bigint,
    renewal_reminder_date date,
    renewal_note text,
    renewal_reminded_at timestamp(0) without time zone,
    branch_id bigint,
    government_entity character varying(255),
    city character varying(255),
    custom_fields json,
    stage_states json,
    work_type character varying(255),
    unit_type character varying(255),
    unit_area text,
    site_address text,
    CONSTRAINT projects_status_check CHECK (((status)::text = ANY ((ARRAY['planning'::character varying, 'in_progress'::character varying, 'on_hold'::character varying, 'completed'::character varying, 'cancelled'::character varying])::text[])))
);

COMMENT ON COLUMN public.projects.consumed_budget_amount IS 'المبلغ المستهلك من الميزانية (عهد مالية)';

COMMENT ON COLUMN public.projects.government_entity IS 'الجهة / الجهة الحكومية';

COMMENT ON COLUMN public.projects.city IS 'المدينة';

CREATE SEQUENCE public.projects_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.projects_id_seq OWNED BY public.projects.id;

CREATE TABLE public.proposals (
    id bigint NOT NULL,
    proposal_number character varying(255),
    client_id bigint,
    client_name character varying(255) NOT NULL,
    client_email character varying(255),
    client_phone character varying(255),
    client_address text,
    items json,
    subtotal numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    tax_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    tax_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    total numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    currency character varying(10) DEFAULT 'EGP'::character varying NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    proposal_date date NOT NULL,
    expiry_date date,
    description text,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.proposals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.proposals_id_seq OWNED BY public.proposals.id;

CREATE TABLE public.push_subscriptions (
    id bigint NOT NULL,
    subscribable_type character varying(255) NOT NULL,
    subscribable_id bigint NOT NULL,
    endpoint character varying(500) NOT NULL,
    public_key character varying(255),
    auth_token character varying(255),
    content_encoding character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.push_subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.push_subscriptions_id_seq OWNED BY public.push_subscriptions.id;

CREATE TABLE public.qr_codes (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    title character varying(255) NOT NULL,
    content text NOT NULL,
    type character varying(255) DEFAULT 'text'::character varying NOT NULL,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    logo_path character varying(255),
    logo_size smallint DEFAULT '50'::smallint NOT NULL,
    size smallint DEFAULT '200'::smallint NOT NULL,
    margin smallint DEFAULT '10'::smallint NOT NULL,
    background_color character varying(7) DEFAULT '#FFFFFF'::character varying NOT NULL,
    foreground_color character varying(7) DEFAULT '#000000'::character varying NOT NULL,
    qr_image_path character varying(255),
    scans_count integer DEFAULT 0 NOT NULL,
    last_scanned_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT qr_codes_status_check CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'inactive'::character varying, 'expired'::character varying])::text[]))),
    CONSTRAINT qr_codes_type_check CHECK (((type)::text = ANY ((ARRAY['text'::character varying, 'url'::character varying, 'wifi'::character varying, 'phone'::character varying, 'sms'::character varying, 'whatsapp'::character varying, 'skype'::character varying, 'upi'::character varying, 'email'::character varying, 'vcard'::character varying])::text[])))
);

COMMENT ON COLUMN public.qr_codes.content IS 'The message/data encoded in QR';

COMMENT ON COLUMN public.qr_codes.logo_size IS 'Logo size percentage';

COMMENT ON COLUMN public.qr_codes.size IS 'QR code size in pixels';

COMMENT ON COLUMN public.qr_codes.margin IS 'QR code margin';

COMMENT ON COLUMN public.qr_codes.qr_image_path IS 'Path to generated QR image';

CREATE SEQUENCE public.qr_codes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.qr_codes_id_seq OWNED BY public.qr_codes.id;

CREATE TABLE public.reconciliations (
    id bigint NOT NULL,
    reconciliation_type character varying(255) NOT NULL,
    reconciliation_date date NOT NULL,
    entity_type character varying(255),
    entity_id bigint,
    account_id bigint,
    system_balance numeric(15,2) NOT NULL,
    actual_balance numeric(15,2) NOT NULL,
    difference numeric(15,2) NOT NULL,
    status character varying(255) DEFAULT 'Pending'::character varying NOT NULL,
    reconciled_by bigint,
    reconciled_at timestamp(0) without time zone,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT reconciliations_reconciliation_type_check CHECK (((reconciliation_type)::text = ANY ((ARRAY['Bank'::character varying, 'Customer'::character varying, 'Vendor'::character varying, 'Account'::character varying])::text[]))),
    CONSTRAINT reconciliations_status_check CHECK (((status)::text = ANY ((ARRAY['Pending'::character varying, 'Reconciled'::character varying, 'Adjustments Needed'::character varying])::text[])))
);

CREATE SEQUENCE public.reconciliations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.reconciliations_id_seq OWNED BY public.reconciliations.id;

CREATE TABLE public.request_approvals (
    id bigint NOT NULL,
    approvable_type character varying(255) NOT NULL,
    approvable_id bigint NOT NULL,
    approval_level character varying(255) NOT NULL,
    action character varying(255) NOT NULL,
    approved_by bigint NOT NULL,
    notes text,
    rejection_reason text,
    approved_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT request_approvals_action_check CHECK (((action)::text = ANY ((ARRAY['approved'::character varying, 'rejected'::character varying])::text[]))),
    CONSTRAINT request_approvals_approval_level_check CHECK (((approval_level)::text = ANY ((ARRAY['hr'::character varying, 'admin'::character varying])::text[])))
);

CREATE SEQUENCE public.request_approvals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.request_approvals_id_seq OWNED BY public.request_approvals.id;

CREATE TABLE public.resource_articles (
    id bigint NOT NULL,
    title character varying(255) NOT NULL,
    slug character varying(160) NOT NULL,
    content text NOT NULL,
    meta_title character varying(255),
    meta_description character varying(320),
    keywords character varying(500),
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    published_at timestamp(0) without time zone,
    primary_site_service_id bigint,
    faq_json json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    cover_image character varying(255),
    show_cta_button boolean DEFAULT false NOT NULL,
    cta_button_text character varying(120) DEFAULT 'سجل معانا'::character varying NOT NULL,
    views_count bigint DEFAULT '0'::bigint NOT NULL,
    category character varying(80),
    tags character varying(400),
    is_free boolean DEFAULT true NOT NULL,
    price numeric(10,2),
    price_currency character varying(10) DEFAULT 'EGP'::character varying NOT NULL,
    price_label character varying(120)
);

CREATE SEQUENCE public.resource_articles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.resource_articles_id_seq OWNED BY public.resource_articles.id;

CREATE TABLE public.roadmap_milestones (
    id bigint NOT NULL,
    roadmap_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    target_date date NOT NULL,
    progress smallint DEFAULT '0'::smallint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    "order" integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT roadmap_milestones_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'in_progress'::character varying, 'completed'::character varying, 'cancelled'::character varying])::text[])))
);

CREATE SEQUENCE public.roadmap_milestones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.roadmap_milestones_id_seq OWNED BY public.roadmap_milestones.id;

CREATE TABLE public.roadmap_phases (
    id bigint NOT NULL,
    roadmap_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    target_date date NOT NULL,
    progress smallint DEFAULT '0'::smallint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    "order" integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT roadmap_phases_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'in_progress'::character varying, 'completed'::character varying, 'cancelled'::character varying])::text[])))
);

CREATE SEQUENCE public.roadmap_phases_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.roadmap_phases_id_seq OWNED BY public.roadmap_phases.id;

CREATE TABLE public.roadmap_task_assignees (
    id bigint NOT NULL,
    roadmap_task_id bigint NOT NULL,
    user_id bigint NOT NULL,
    assigned_by bigint,
    role character varying(255) DEFAULT 'primary'::character varying NOT NULL,
    assigned_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT roadmap_task_assignees_role_check CHECK (((role)::text = ANY ((ARRAY['primary'::character varying, 'secondary'::character varying])::text[])))
);

CREATE SEQUENCE public.roadmap_task_assignees_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.roadmap_task_assignees_id_seq OWNED BY public.roadmap_task_assignees.id;

CREATE TABLE public.roadmap_tasks (
    id bigint NOT NULL,
    roadmap_id bigint,
    phase_id bigint,
    parent_task_id bigint,
    task_id bigint,
    name character varying(255) NOT NULL,
    description text,
    progress smallint DEFAULT '0'::smallint NOT NULL,
    status character varying(255) DEFAULT 'todo'::character varying NOT NULL,
    start_date date,
    due_date date,
    priority character varying(255) DEFAULT 'medium'::character varying NOT NULL,
    "order" integer DEFAULT 0 NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT roadmap_tasks_priority_check CHECK (((priority)::text = ANY ((ARRAY['low'::character varying, 'medium'::character varying, 'high'::character varying, 'urgent'::character varying])::text[]))),
    CONSTRAINT roadmap_tasks_status_check CHECK (((status)::text = ANY ((ARRAY['todo'::character varying, 'in_progress'::character varying, 'review'::character varying, 'completed'::character varying, 'cancelled'::character varying])::text[])))
);

CREATE SEQUENCE public.roadmap_tasks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.roadmap_tasks_id_seq OWNED BY public.roadmap_tasks.id;

CREATE TABLE public.roadmaps (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    project_id bigint,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    progress smallint DEFAULT '0'::smallint NOT NULL,
    start_date date NOT NULL,
    end_date date,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    type character varying(255) DEFAULT 'project'::character varying NOT NULL,
    tenant_id bigint,
    CONSTRAINT roadmaps_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'active'::character varying, 'completed'::character varying, 'cancelled'::character varying])::text[]))),
    CONSTRAINT roadmaps_type_check CHECK (((type)::text = ANY ((ARRAY['company'::character varying, 'project'::character varying])::text[])))
);

CREATE SEQUENCE public.roadmaps_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.roadmaps_id_seq OWNED BY public.roadmaps.id;

CREATE TABLE public.role_permission (
    id bigint NOT NULL,
    role_id bigint NOT NULL,
    permission_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.role_permission_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.role_permission_id_seq OWNED BY public.role_permission.id;

CREATE TABLE public.roles (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    name_ar character varying(255),
    slug character varying(255) NOT NULL,
    description text,
    description_ar text,
    is_system boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.roles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.roles_id_seq OWNED BY public.roles.id;

CREATE TABLE public.salaries (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    year integer NOT NULL,
    month integer NOT NULL,
    base_salary numeric(10,2) NOT NULL,
    bonuses numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    deductions numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    overtime numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    net_salary numeric(10,2) NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    payment_date date,
    notes text,
    processed_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    fiscal_period_id bigint,
    breakdown json,
    tenant_id bigint,
    payment_method character varying(30),
    bank_account_id bigint,
    employer_insurance numeric(10,2) DEFAULT '0'::numeric NOT NULL
);

CREATE SEQUENCE public.salaries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.salaries_id_seq OWNED BY public.salaries.id;

CREATE TABLE public.salary_adjustment_requests (
    id bigint NOT NULL,
    tenant_id bigint,
    user_id bigint NOT NULL,
    created_by bigint,
    type character varying(20) NOT NULL,
    amount numeric(12,2) NOT NULL,
    month smallint NOT NULL,
    year smallint NOT NULL,
    reason text NOT NULL,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    manager_approved_by bigint,
    manager_approved_at timestamp(0) without time zone,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    rejection_reason text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    group_id character varying(36),
    original_month smallint,
    original_year smallint
);

CREATE SEQUENCE public.salary_adjustment_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.salary_adjustment_requests_id_seq OWNED BY public.salary_adjustment_requests.id;

CREATE TABLE public.salary_advance_postponements (
    id bigint NOT NULL,
    salary_advance_request_id bigint NOT NULL,
    month smallint NOT NULL,
    year smallint NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    status character varying(10) DEFAULT 'approved'::character varying NOT NULL,
    reason character varying(500),
    rejection_reason character varying(500),
    decided_by bigint,
    decided_at timestamp(0) without time zone
);

CREATE SEQUENCE public.salary_advance_postponements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.salary_advance_postponements_id_seq OWNED BY public.salary_advance_postponements.id;

CREATE TABLE public.salary_advance_requests (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    amount numeric(10,2) NOT NULL,
    reason text NOT NULL,
    repayment_type character varying(255) DEFAULT 'single'::character varying NOT NULL,
    installment_months integer,
    monthly_deduction numeric(10,2),
    expected_repayment_date date,
    status character varying(255) DEFAULT 'pending_hr_review'::character varying NOT NULL,
    hr_notes text,
    admin_notes text,
    hr_reviewed_by bigint,
    hr_reviewed_at timestamp(0) without time zone,
    admin_reviewed_by bigint,
    admin_reviewed_at timestamp(0) without time zone,
    rejection_reason text,
    disbursement_date date,
    remaining_balance numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    attachment character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    payment_method character varying(30),
    bank_account_id bigint,
    repayment_start_date date,
    CONSTRAINT salary_advance_requests_repayment_type_check CHECK (((repayment_type)::text = ANY ((ARRAY['single'::character varying, 'installments'::character varying])::text[]))),
    CONSTRAINT salary_advance_requests_status_check CHECK (((status)::text = ANY ((ARRAY['pending_hr_review'::character varying, 'pending_admin_review'::character varying, 'approved'::character varying, 'rejected'::character varying, 'disbursed'::character varying, 'repaid'::character varying])::text[])))
);

CREATE SEQUENCE public.salary_advance_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.salary_advance_requests_id_seq OWNED BY public.salary_advance_requests.id;

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);

CREATE TABLE public.settlement_entries (
    id bigint NOT NULL,
    client_file_id bigint NOT NULL,
    entry_date date NOT NULL,
    description character varying(255) NOT NULL,
    fees numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    charges numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    payment numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

COMMENT ON COLUMN public.settlement_entries.entry_date IS 'التاريخ';

COMMENT ON COLUMN public.settlement_entries.description IS 'بيان الاعمال';

COMMENT ON COLUMN public.settlement_entries.fees IS 'اتعاب';

COMMENT ON COLUMN public.settlement_entries.charges IS 'رسوم';

COMMENT ON COLUMN public.settlement_entries.payment IS 'الدفعات';

CREATE SEQUENCE public.settlement_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.settlement_entries_id_seq OWNED BY public.settlement_entries.id;

CREATE TABLE public.shifts (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    name_ar character varying(255),
    shift_type character varying(255) DEFAULT 'regular'::character varying NOT NULL,
    start_time time(0) without time zone NOT NULL,
    end_time time(0) without time zone NOT NULL,
    duration_minutes integer DEFAULT 480 NOT NULL,
    break_start_time time(0) without time zone,
    break_end_time time(0) without time zone,
    break_duration_minutes integer DEFAULT 60 NOT NULL,
    working_days json,
    color character varying(255) DEFAULT '#3B82F6'::character varying NOT NULL,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.shifts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.shifts_id_seq OWNED BY public.shifts.id;

CREATE TABLE public.short_leave_requests (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    date date NOT NULL,
    start_time time(0) without time zone,
    end_time time(0) without time zone,
    duration_minutes integer,
    type character varying(255) DEFAULT 'other'::character varying NOT NULL,
    reason text NOT NULL,
    status character varying(255) DEFAULT 'pending_hr_review'::character varying NOT NULL,
    hr_notes text,
    admin_notes text,
    hr_reviewed_by bigint,
    hr_reviewed_at timestamp(0) without time zone,
    admin_reviewed_by bigint,
    admin_reviewed_at timestamp(0) without time zone,
    rejection_reason text,
    attachment character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT short_leave_requests_status_check CHECK (((status)::text = ANY ((ARRAY['pending_hr_review'::character varying, 'pending_admin_review'::character varying, 'approved'::character varying, 'rejected'::character varying])::text[]))),
    CONSTRAINT short_leave_requests_type_check CHECK (((type)::text = ANY ((ARRAY['half_day'::character varying, 'early_leave'::character varying, 'late_arrival'::character varying, 'other'::character varying])::text[])))
);

CREATE SEQUENCE public.short_leave_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.short_leave_requests_id_seq OWNED BY public.short_leave_requests.id;

CREATE TABLE public.site_contact_infos (
    id bigint NOT NULL,
    type character varying(32) NOT NULL,
    label character varying(120),
    value text NOT NULL,
    value_extra character varying(2000),
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    slug character varying(120),
    locality character varying(120),
    governorate character varying(120),
    telephone character varying(40)
);

CREATE SEQUENCE public.site_contact_infos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.site_contact_infos_id_seq OWNED BY public.site_contact_infos.id;

CREATE TABLE public.site_services (
    id bigint NOT NULL,
    title character varying(255) NOT NULL,
    slug character varying(120),
    description text,
    icon character varying(80),
    category character varying(60),
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    meta_title character varying(255),
    meta_description character varying(320)
);

CREATE SEQUENCE public.site_services_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.site_services_id_seq OWNED BY public.site_services.id;

CREATE TABLE public.stock_count_lines (
    id bigint NOT NULL,
    stock_count_id bigint NOT NULL,
    item_id bigint NOT NULL,
    system_qty integer NOT NULL,
    counted_qty integer
);

CREATE SEQUENCE public.stock_count_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.stock_count_lines_id_seq OWNED BY public.stock_count_lines.id;

CREATE TABLE public.stock_counts (
    id bigint NOT NULL,
    tenant_id bigint,
    warehouse_id bigint NOT NULL,
    count_date date NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    notes text,
    created_by bigint,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.stock_counts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.stock_counts_id_seq OWNED BY public.stock_counts.id;

CREATE TABLE public.stock_movements (
    id bigint NOT NULL,
    tenant_id bigint,
    warehouse_id bigint,
    item_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    quantity integer NOT NULL,
    previous_quantity integer NOT NULL,
    new_quantity integer NOT NULL,
    from_warehouse_id bigint,
    to_warehouse_id bigint,
    reference_type character varying(255),
    reference_id bigint,
    user_id bigint,
    notes text,
    movement_date timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    number character varying(30),
    client_id bigint,
    reserved_consumed integer DEFAULT 0 NOT NULL,
    cost_center character varying(150),
    project_id bigint,
    cost_center_id bigint
);

CREATE SEQUENCE public.stock_movements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.stock_movements_id_seq OWNED BY public.stock_movements.id;

CREATE TABLE public.supplier_invoices (
    id bigint NOT NULL,
    tenant_id bigint,
    supplier_id bigint NOT NULL,
    invoice_number character varying(100) NOT NULL,
    invoice_date date NOT NULL,
    due_date date NOT NULL,
    supply_order_id bigint,
    project_id bigint,
    account_id bigint NOT NULL,
    subtotal numeric(15,2) NOT NULL,
    tax_amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    cost_center_id bigint
);

CREATE SEQUENCE public.supplier_invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.supplier_invoices_id_seq OWNED BY public.supplier_invoices.id;

CREATE TABLE public.supplier_payments (
    id bigint NOT NULL,
    tenant_id bigint,
    supplier_id bigint NOT NULL,
    amount numeric(15,2) NOT NULL,
    payment_date date NOT NULL,
    payment_method character varying(30) DEFAULT 'cash'::character varying NOT NULL,
    bank_account_id bigint,
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    is_advance boolean DEFAULT false NOT NULL,
    project_id bigint,
    cost_center_id bigint
);

CREATE SEQUENCE public.supplier_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.supplier_payments_id_seq OWNED BY public.supplier_payments.id;

CREATE TABLE public.suppliers (
    id bigint NOT NULL,
    tenant_id bigint,
    name character varying(255) NOT NULL,
    phone character varying(50),
    email character varying(255),
    contact_person character varying(255),
    category character varying(255),
    address character varying(255),
    notes text,
    status character varying(20) DEFAULT 'active'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    kind character varying(20) DEFAULT 'supplier'::character varying NOT NULL,
    tax_number character varying(50),
    commercial_register character varying(50)
);

CREATE SEQUENCE public.suppliers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.suppliers_id_seq OWNED BY public.suppliers.id;

CREATE TABLE public.supply_orders (
    id bigint NOT NULL,
    tenant_id bigint,
    client_id bigint NOT NULL,
    number character varying(40) NOT NULL,
    status character varying(255) DEFAULT 'requested'::character varying NOT NULL,
    requested_by bigint,
    requested_at timestamp(0) without time zone NOT NULL,
    received_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    supplier_id bigint,
    notes text,
    project_id bigint,
    CONSTRAINT supply_orders_status_check CHECK (((status)::text = ANY ((ARRAY['requested'::character varying, 'ordered'::character varying, 'received'::character varying, 'cancelled'::character varying])::text[])))
);

CREATE SEQUENCE public.supply_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.supply_orders_id_seq OWNED BY public.supply_orders.id;

CREATE TABLE public.system_settings (
    id bigint NOT NULL,
    reset_file_numbering_per_branch boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    auto_create_project_from_contract boolean DEFAULT false NOT NULL
);

CREATE SEQUENCE public.system_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.system_settings_id_seq OWNED BY public.system_settings.id;

CREATE TABLE public.tags (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    color character varying(7) NOT NULL,
    icon character varying(50),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.tags_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tags_id_seq OWNED BY public.tags.id;

CREATE TABLE public.task_activities (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    user_id bigint NOT NULL,
    action character varying(100) NOT NULL,
    field_name character varying(100),
    old_value text,
    new_value text,
    description text,
    created_at timestamp(0) without time zone NOT NULL,
    tenant_id bigint
);

CREATE SEQUENCE public.task_activities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.task_activities_id_seq OWNED BY public.task_activities.id;

CREATE TABLE public.task_attachments (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    filename character varying(255) NOT NULL,
    original_filename character varying(255) NOT NULL,
    file_path character varying(500) NOT NULL,
    file_size bigint NOT NULL,
    mime_type character varying(100) NOT NULL,
    uploaded_by bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    view_count integer DEFAULT 0 NOT NULL,
    is_completed boolean DEFAULT false NOT NULL,
    tenant_id bigint
);

CREATE SEQUENCE public.task_attachments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.task_attachments_id_seq OWNED BY public.task_attachments.id;

CREATE TABLE public.task_comment_attachments (
    id bigint NOT NULL,
    task_comment_id bigint NOT NULL,
    file_path character varying(255) NOT NULL,
    original_filename character varying(255) NOT NULL,
    mime_type character varying(100) NOT NULL,
    file_size bigint DEFAULT '0'::bigint NOT NULL,
    type character varying(20) DEFAULT 'file'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.task_comment_attachments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.task_comment_attachments_id_seq OWNED BY public.task_comment_attachments.id;

CREATE TABLE public.task_comments (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    user_id bigint NOT NULL,
    content text NOT NULL,
    is_edited boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    type character varying(20) DEFAULT 'text'::character varying NOT NULL,
    read_at timestamp(0) without time zone,
    location_lat numeric(10,8),
    location_lng numeric(11,8),
    location_label character varying(500),
    tenant_id bigint
);

CREATE SEQUENCE public.task_comments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.task_comments_id_seq OWNED BY public.task_comments.id;

CREATE TABLE public.task_dependencies (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    depends_on_task_id bigint NOT NULL,
    created_by bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.task_dependencies_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.task_dependencies_id_seq OWNED BY public.task_dependencies.id;

CREATE TABLE public.task_subtask_attachments (
    id bigint NOT NULL,
    task_subtask_id bigint NOT NULL,
    filename character varying(255) NOT NULL,
    original_filename character varying(255) NOT NULL,
    file_path character varying(500) NOT NULL,
    file_size bigint NOT NULL,
    mime_type character varying(100) NOT NULL,
    uploaded_by bigint NOT NULL,
    view_count integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.task_subtask_attachments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.task_subtask_attachments_id_seq OWNED BY public.task_subtask_attachments.id;

CREATE TABLE public.task_subtasks (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    title character varying(255) NOT NULL,
    government_entity character varying(255),
    city character varying(255),
    is_completed boolean DEFAULT false NOT NULL,
    assigned_to bigint,
    order_index integer DEFAULT 0 NOT NULL,
    created_by bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.task_subtasks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.task_subtasks_id_seq OWNED BY public.task_subtasks.id;

CREATE TABLE public.task_tag (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    tag_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.task_tag_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.task_tag_id_seq OWNED BY public.task_tag.id;

CREATE TABLE public.tasks (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    government_entity character varying(255),
    city character varying(255),
    project_id bigint NOT NULL,
    assigned_to bigint,
    priority character varying(255) DEFAULT 'medium'::character varying NOT NULL,
    status character varying(255) DEFAULT 'todo'::character varying NOT NULL,
    progress smallint DEFAULT '0'::smallint NOT NULL,
    start_date date,
    due_date date,
    completed_at date,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT tasks_priority_check CHECK (((priority)::text = ANY ((ARRAY['low'::character varying, 'medium'::character varying, 'high'::character varying, 'urgent'::character varying])::text[]))),
    CONSTRAINT tasks_status_check CHECK (((status)::text = ANY ((ARRAY['todo'::character varying, 'in_progress'::character varying, 'review'::character varying, 'completed'::character varying, 'cancelled'::character varying])::text[])))
);

CREATE SEQUENCE public.tasks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tasks_id_seq OWNED BY public.tasks.id;

CREATE TABLE public.tenant_role_work_counters (
    id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    role_key character varying(64) NOT NULL,
    projects_total integer DEFAULT 0 NOT NULL,
    projects_planning integer DEFAULT 0 NOT NULL,
    projects_in_progress integer DEFAULT 0 NOT NULL,
    projects_on_hold integer DEFAULT 0 NOT NULL,
    projects_completed integer DEFAULT 0 NOT NULL,
    projects_cancelled integer DEFAULT 0 NOT NULL,
    tasks_total integer DEFAULT 0 NOT NULL,
    tasks_todo integer DEFAULT 0 NOT NULL,
    tasks_in_progress integer DEFAULT 0 NOT NULL,
    tasks_review integer DEFAULT 0 NOT NULL,
    tasks_completed integer DEFAULT 0 NOT NULL,
    tasks_cancelled integer DEFAULT 0 NOT NULL,
    contracts_total integer DEFAULT 0 NOT NULL,
    contracts_draft integer DEFAULT 0 NOT NULL,
    contracts_active integer DEFAULT 0 NOT NULL,
    contracts_completed integer DEFAULT 0 NOT NULL,
    contracts_cancelled integer DEFAULT 0 NOT NULL,
    contracts_expired integer DEFAULT 0 NOT NULL,
    contracts_active_value_sum numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.tenant_role_work_counters_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tenant_role_work_counters_id_seq OWNED BY public.tenant_role_work_counters.id;

CREATE TABLE public.tenant_work_counters (
    id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    projects_total integer DEFAULT 0 NOT NULL,
    projects_planning integer DEFAULT 0 NOT NULL,
    projects_in_progress integer DEFAULT 0 NOT NULL,
    projects_on_hold integer DEFAULT 0 NOT NULL,
    projects_completed integer DEFAULT 0 NOT NULL,
    projects_cancelled integer DEFAULT 0 NOT NULL,
    tasks_total integer DEFAULT 0 NOT NULL,
    tasks_todo integer DEFAULT 0 NOT NULL,
    tasks_in_progress integer DEFAULT 0 NOT NULL,
    tasks_review integer DEFAULT 0 NOT NULL,
    tasks_completed integer DEFAULT 0 NOT NULL,
    tasks_cancelled integer DEFAULT 0 NOT NULL,
    contracts_total integer DEFAULT 0 NOT NULL,
    contracts_draft integer DEFAULT 0 NOT NULL,
    contracts_active integer DEFAULT 0 NOT NULL,
    contracts_completed integer DEFAULT 0 NOT NULL,
    contracts_cancelled integer DEFAULT 0 NOT NULL,
    contracts_expired integer DEFAULT 0 NOT NULL,
    contracts_active_value_sum numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    reconcile_version integer DEFAULT 0 NOT NULL,
    reconciled_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.tenant_work_counters_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tenant_work_counters_id_seq OWNED BY public.tenant_work_counters.id;

CREATE TABLE public.tenants (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    domain character varying(255),
    email character varying(255),
    phone character varying(255),
    address character varying(255),
    logo character varying(255),
    timezone character varying(50) DEFAULT 'Africa/Cairo'::character varying NOT NULL,
    locale character varying(10) DEFAULT 'ar'::character varying NOT NULL,
    settings json,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    trial_ends_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT tenants_status_check CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'suspended'::character varying, 'trial'::character varying])::text[])))
);

COMMENT ON COLUMN public.tenants.slug IS 'Subdomain or tenant identifier';

COMMENT ON COLUMN public.tenants.domain IS 'Custom domain if any';

COMMENT ON COLUMN public.tenants.settings IS 'Tenant-specific config';

CREATE SEQUENCE public.tenants_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tenants_id_seq OWNED BY public.tenants.id;

CREATE TABLE public.ticket_messages (
    id bigint NOT NULL,
    ticket_id bigint NOT NULL,
    user_id bigint NOT NULL,
    message text NOT NULL,
    is_internal boolean DEFAULT false NOT NULL,
    attachments json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.ticket_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.ticket_messages_id_seq OWNED BY public.ticket_messages.id;

CREATE TABLE public.tickets (
    id bigint NOT NULL,
    ticket_number character varying(255) NOT NULL,
    subject character varying(255) NOT NULL,
    description text NOT NULL,
    requester_id bigint NOT NULL,
    assigned_to bigint,
    client_id bigint,
    status character varying(255) DEFAULT 'open'::character varying NOT NULL,
    priority character varying(255) DEFAULT 'medium'::character varying NOT NULL,
    type character varying(255),
    category character varying(255),
    last_response_at timestamp(0) without time zone,
    resolved_at timestamp(0) without time zone,
    closed_at timestamp(0) without time zone,
    resolution_notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT tickets_priority_check CHECK (((priority)::text = ANY ((ARRAY['low'::character varying, 'medium'::character varying, 'high'::character varying, 'urgent'::character varying])::text[]))),
    CONSTRAINT tickets_status_check CHECK (((status)::text = ANY ((ARRAY['open'::character varying, 'pending'::character varying, 'resolved'::character varying, 'closed'::character varying])::text[])))
);

CREATE SEQUENCE public.tickets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tickets_id_seq OWNED BY public.tickets.id;

CREATE TABLE public.timesheets (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    project_id bigint,
    task_id bigint,
    date date NOT NULL,
    start_time time(0) without time zone,
    end_time time(0) without time zone,
    hours numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    description text,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    approved_by bigint,
    approved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    progress_percentage smallint,
    due_date date,
    is_delayed boolean DEFAULT false NOT NULL,
    delay_notes text,
    tenant_id bigint,
    attendance_log_id bigint,
    CONSTRAINT timesheets_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'pending'::character varying, 'approved'::character varying, 'rejected'::character varying])::text[])))
);

CREATE SEQUENCE public.timesheets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.timesheets_id_seq OWNED BY public.timesheets.id;

CREATE TABLE public.training_courses (
    id bigint NOT NULL,
    tenant_id bigint,
    title character varying(255) NOT NULL,
    provider character varying(255),
    description text,
    starts_on date NOT NULL,
    ends_on date,
    cost_per_person numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    status character varying(20) DEFAULT 'open'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.training_courses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.training_courses_id_seq OWNED BY public.training_courses.id;

CREATE TABLE public.training_nominations (
    id bigint NOT NULL,
    tenant_id bigint,
    training_course_id bigint NOT NULL,
    user_id bigint NOT NULL,
    nominated_by bigint,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    rejection_reason text,
    expense_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.training_nominations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.training_nominations_id_seq OWNED BY public.training_nominations.id;

CREATE TABLE public.trip_section_fields (
    id bigint NOT NULL,
    trip_section_id bigint NOT NULL,
    key character varying(255) NOT NULL,
    value text,
    "order" integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.trip_section_fields_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.trip_section_fields_id_seq OWNED BY public.trip_section_fields.id;

CREATE TABLE public.trip_sections (
    id bigint NOT NULL,
    trip_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    "order" integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.trip_sections_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.trip_sections_id_seq OWNED BY public.trip_sections.id;

CREATE TABLE public.trips (
    id bigint NOT NULL,
    vehicle_id bigint NOT NULL,
    trip_name character varying(255) NOT NULL,
    description text,
    trip_date date NOT NULL,
    start_time time(0) without time zone,
    end_time time(0) without time zone,
    duration_minutes integer,
    origin character varying(255),
    destination character varying(255),
    distance_km numeric(10,2),
    cost numeric(10,2) DEFAULT '0'::numeric NOT NULL,
    driver_type character varying(255) DEFAULT 'employee'::character varying NOT NULL,
    driver_id bigint,
    external_driver_name character varying(255),
    external_driver_phone character varying(255),
    external_driver_id_number character varying(255),
    notes text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    payment_method character varying(30),
    bank_account_id bigint,
    project_id bigint,
    CONSTRAINT trips_driver_type_check CHECK (((driver_type)::text = ANY ((ARRAY['employee'::character varying, 'external'::character varying])::text[])))
);

CREATE SEQUENCE public.trips_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.trips_id_seq OWNED BY public.trips.id;

CREATE TABLE public.user_invites (
    id bigint NOT NULL,
    email character varying(255),
    token_hash character varying(64) NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    created_by bigint,
    used_at timestamp(0) without time zone,
    tenant_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.user_invites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.user_invites_id_seq OWNED BY public.user_invites.id;

CREATE TABLE public.user_permission_overrides (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    permission_id bigint NOT NULL,
    granted boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    tenant_id bigint
);

CREATE SEQUENCE public.user_permission_overrides_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.user_permission_overrides_id_seq OWNED BY public.user_permission_overrides.id;

CREATE TABLE public.user_role (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    role_id bigint NOT NULL,
    assigned_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    assigned_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.user_role_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.user_role_id_seq OWNED BY public.user_role.id;

CREATE TABLE public.user_security_events (
    id bigint NOT NULL,
    user_id bigint,
    session_id character varying(191),
    event_type character varying(40) NOT NULL,
    ip_address character varying(45),
    user_agent text,
    device_label character varying(512),
    location_summary character varying(512),
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.user_security_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.user_security_events_id_seq OWNED BY public.user_security_events.id;

CREATE TABLE public.user_security_profiles (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    last_login_ip character varying(45),
    last_login_country character varying(8),
    last_user_agent_hash character varying(64),
    last_lat numeric(10,7),
    last_lng numeric(10,7),
    last_login_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.user_security_profiles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.user_security_profiles_id_seq OWNED BY public.user_security_profiles.id;

CREATE TABLE public.user_sessions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    personal_access_token_id bigint,
    laravel_session_id character varying(191),
    device_info text,
    ip_address character varying(45),
    user_agent text,
    expires_at timestamp(0) without time zone,
    last_seen_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.user_sessions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.user_sessions_id_seq OWNED BY public.user_sessions.id;

CREATE TABLE public.user_work_site (
    user_id bigint NOT NULL,
    work_site_id bigint NOT NULL
);

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    first_name character varying(255),
    last_name character varying(255),
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    role character varying(255) DEFAULT 'client'::character varying NOT NULL,
    department_id bigint,
    designation_id bigint,
    employee_code character varying(255),
    phone character varying(255),
    date_of_birth date,
    gender character varying(255),
    joining_date date,
    employment_type character varying(255),
    salary numeric(10,2),
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    address text,
    city character varying(255),
    postal_code character varying(255),
    emergency_contact_name character varying(255),
    emergency_contact_phone character varying(255),
    profile_picture character varying(255),
    permissions json,
    last_activity_at timestamp(0) without time zone,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    two_factor_secret text,
    two_factor_recovery_codes text,
    two_factor_confirmed_at timestamp(0) without time zone,
    termination_date date,
    branch_id bigint,
    tenant_id bigint,
    notify_project_chat boolean DEFAULT true NOT NULL,
    notification_preferences json,
    payroll_mode character varying(20) DEFAULT 'schema'::character varying NOT NULL,
    payroll_schema_id bigint,
    payroll_custom_json json,
    portal_password_recoverable text,
    must_change_password boolean DEFAULT false NOT NULL,
    areas json,
    default_cost_center_id bigint,
    portal_client_id bigint,
    manager_id bigint,
    work_site_id bigint,
    project_cost_basis character varying(10) DEFAULT 'hours'::character varying NOT NULL,
    pay_type character varying(10) DEFAULT 'monthly'::character varying NOT NULL,
    marital_status character varying(20),
    experience_years smallint,
    social_insured boolean DEFAULT false NOT NULL,
    social_insurance_number character varying(50),
    social_insurable_wage numeric(10,2),
    social_insurance_start_date date,
    medical_insured boolean DEFAULT false NOT NULL,
    medical_card_number character varying(50),
    medical_plan_id bigint,
    medical_insurance_start_date date,
    CONSTRAINT users_employment_type_check CHECK (((employment_type)::text = ANY ((ARRAY['full-time'::character varying, 'part-time'::character varying, 'contract'::character varying])::text[]))),
    CONSTRAINT users_gender_check CHECK (((gender)::text = ANY ((ARRAY['male'::character varying, 'female'::character varying])::text[]))),
    CONSTRAINT users_status_check CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'inactive'::character varying, 'suspended'::character varying, 'on_leave'::character varying, 'terminated'::character varying])::text[])))
);

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;

CREATE TABLE public.vehicles (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    plate_number character varying(255) NOT NULL,
    type character varying(255),
    brand character varying(255),
    model character varying(255),
    year integer,
    color character varying(255),
    source_type character varying(255) DEFAULT 'asset'::character varying NOT NULL,
    asset_id bigint,
    rental_company character varying(255),
    rental_contact character varying(255),
    rental_cost numeric(10,2),
    status character varying(255) DEFAULT 'available'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    tenant_id bigint,
    CONSTRAINT vehicles_source_type_check CHECK (((source_type)::text = ANY ((ARRAY['asset'::character varying, 'rented'::character varying])::text[]))),
    CONSTRAINT vehicles_status_check CHECK (((status)::text = ANY ((ARRAY['available'::character varying, 'in_use'::character varying, 'maintenance'::character varying, 'out_of_service'::character varying])::text[])))
);

CREATE SEQUENCE public.vehicles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.vehicles_id_seq OWNED BY public.vehicles.id;

CREATE TABLE public.voucher_attachments (
    id bigint NOT NULL,
    voucher_id bigint NOT NULL,
    original_filename character varying(255) NOT NULL,
    file_path character varying(255) NOT NULL,
    file_size bigint NOT NULL,
    uploaded_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.voucher_attachments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.voucher_attachments_id_seq OWNED BY public.voucher_attachments.id;

CREATE TABLE public.voucher_counters (
    type character varying(10) NOT NULL,
    last bigint DEFAULT '0'::bigint NOT NULL
);

CREATE TABLE public.vouchers (
    id bigint NOT NULL,
    tenant_id bigint,
    type character varying(10) NOT NULL,
    number bigint NOT NULL,
    book_number character varying(50),
    source_type character varying(40) NOT NULL,
    source_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.vouchers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.vouchers_id_seq OWNED BY public.vouchers.id;

CREATE TABLE public.warehouses (
    id bigint NOT NULL,
    tenant_id bigint,
    name character varying(255) NOT NULL,
    code character varying(50),
    location character varying(255),
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    type character varying(20) DEFAULT 'main'::character varying NOT NULL,
    client_id bigint,
    capacity integer,
    project_id bigint
);

CREATE SEQUENCE public.warehouses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.warehouses_id_seq OWNED BY public.warehouses.id;

CREATE TABLE public.work_sites (
    id bigint NOT NULL,
    tenant_id bigint,
    name character varying(255) NOT NULL,
    lat numeric(10,7) NOT NULL,
    lng numeric(10,7) NOT NULL,
    radius integer DEFAULT 100 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    project_id bigint,
    deleted_at timestamp(0) without time zone
);

CREATE SEQUENCE public.work_sites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.work_sites_id_seq OWNED BY public.work_sites.id;

CREATE TABLE public.workflow_stages (
    id bigint NOT NULL,
    tenant_id bigint NOT NULL,
    key character varying(20) NOT NULL,
    name character varying(60) NOT NULL,
    role character varying(255),
    "position" smallint NOT NULL,
    active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    merged_into character varying(20),
    icon character varying(60),
    department character varying(40),
    config json,
    client_id bigint
);

CREATE SEQUENCE public.workflow_stages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.workflow_stages_id_seq OWNED BY public.workflow_stages.id;

ALTER TABLE ONLY public.account_analyses ALTER COLUMN id SET DEFAULT nextval('public.account_analyses_id_seq'::regclass);

ALTER TABLE ONLY public.account_balances ALTER COLUMN id SET DEFAULT nextval('public.account_balances_id_seq'::regclass);

ALTER TABLE ONLY public.ai_brain_alerts ALTER COLUMN id SET DEFAULT nextval('public.ai_brain_alerts_id_seq'::regclass);

ALTER TABLE ONLY public.api_refresh_tokens ALTER COLUMN id SET DEFAULT nextval('public.api_refresh_tokens_id_seq'::regclass);

ALTER TABLE ONLY public.appreciations ALTER COLUMN id SET DEFAULT nextval('public.appreciations_id_seq'::regclass);

ALTER TABLE ONLY public.article_leads ALTER COLUMN id SET DEFAULT nextval('public.article_leads_id_seq'::regclass);

ALTER TABLE ONLY public.asset_additions ALTER COLUMN id SET DEFAULT nextval('public.asset_additions_id_seq'::regclass);

ALTER TABLE ONLY public.asset_custody_logs ALTER COLUMN id SET DEFAULT nextval('public.asset_custody_logs_id_seq'::regclass);

ALTER TABLE ONLY public.asset_depreciations ALTER COLUMN id SET DEFAULT nextval('public.asset_depreciations_id_seq'::regclass);

ALTER TABLE ONLY public.assets ALTER COLUMN id SET DEFAULT nextval('public.assets_id_seq'::regclass);

ALTER TABLE ONLY public.attendance_logs ALTER COLUMN id SET DEFAULT nextval('public.attendance_logs_id_seq'::regclass);

ALTER TABLE ONLY public.attendance_requests ALTER COLUMN id SET DEFAULT nextval('public.attendance_requests_id_seq'::regclass);

ALTER TABLE ONLY public.attendances ALTER COLUMN id SET DEFAULT nextval('public.attendances_id_seq'::regclass);

ALTER TABLE ONLY public.audit_logs ALTER COLUMN id SET DEFAULT nextval('public.audit_logs_id_seq'::regclass);

ALTER TABLE ONLY public.auth_audit_logs ALTER COLUMN id SET DEFAULT nextval('public.auth_audit_logs_id_seq'::regclass);

ALTER TABLE ONLY public.autonomous_system_alerts ALTER COLUMN id SET DEFAULT nextval('public.autonomous_system_alerts_id_seq'::regclass);

ALTER TABLE ONLY public.autonomous_system_config ALTER COLUMN id SET DEFAULT nextval('public.autonomous_system_config_id_seq'::regclass);

ALTER TABLE ONLY public.autonomous_system_insights ALTER COLUMN id SET DEFAULT nextval('public.autonomous_system_insights_id_seq'::regclass);

ALTER TABLE ONLY public.autonomous_system_metrics ALTER COLUMN id SET DEFAULT nextval('public.autonomous_system_metrics_id_seq'::regclass);

ALTER TABLE ONLY public.autonomous_system_repair_logs ALTER COLUMN id SET DEFAULT nextval('public.autonomous_system_repair_logs_id_seq'::regclass);

ALTER TABLE ONLY public.award_types ALTER COLUMN id SET DEFAULT nextval('public.award_types_id_seq'::regclass);

ALTER TABLE ONLY public.bank_accounts ALTER COLUMN id SET DEFAULT nextval('public.bank_accounts_id_seq'::regclass);

ALTER TABLE ONLY public.bank_instrument_movements ALTER COLUMN id SET DEFAULT nextval('public.bank_instrument_movements_id_seq'::regclass);

ALTER TABLE ONLY public.bank_instruments ALTER COLUMN id SET DEFAULT nextval('public.bank_instruments_id_seq'::regclass);

ALTER TABLE ONLY public.bank_statement_lines ALTER COLUMN id SET DEFAULT nextval('public.bank_statement_lines_id_seq'::regclass);

ALTER TABLE ONLY public.blog_section_settings ALTER COLUMN id SET DEFAULT nextval('public.blog_section_settings_id_seq'::regclass);

ALTER TABLE ONLY public.branches ALTER COLUMN id SET DEFAULT nextval('public.branches_id_seq'::regclass);

ALTER TABLE ONLY public.budgets ALTER COLUMN id SET DEFAULT nextval('public.budgets_id_seq'::regclass);

ALTER TABLE ONLY public.calendar_events ALTER COLUMN id SET DEFAULT nextval('public.calendar_events_id_seq'::regclass);

ALTER TABLE ONLY public.cash_transfers ALTER COLUMN id SET DEFAULT nextval('public.cash_transfers_id_seq'::regclass);

ALTER TABLE ONLY public.chart_of_accounts ALTER COLUMN id SET DEFAULT nextval('public.chart_of_accounts_id_seq'::regclass);

ALTER TABLE ONLY public.cheques ALTER COLUMN id SET DEFAULT nextval('public.cheques_id_seq'::regclass);

ALTER TABLE ONLY public.client_activities ALTER COLUMN id SET DEFAULT nextval('public.client_activities_id_seq'::regclass);

ALTER TABLE ONLY public.client_assignments ALTER COLUMN id SET DEFAULT nextval('public.client_assignments_id_seq'::regclass);

ALTER TABLE ONLY public.client_boq_items ALTER COLUMN id SET DEFAULT nextval('public.client_boq_items_id_seq'::regclass);

ALTER TABLE ONLY public.client_boqs ALTER COLUMN id SET DEFAULT nextval('public.client_boqs_id_seq'::regclass);

ALTER TABLE ONLY public.client_documents ALTER COLUMN id SET DEFAULT nextval('public.client_documents_id_seq'::regclass);

ALTER TABLE ONLY public.client_file_invoice_payments ALTER COLUMN id SET DEFAULT nextval('public.client_file_invoice_payments_id_seq'::regclass);

ALTER TABLE ONLY public.client_file_invoices ALTER COLUMN id SET DEFAULT nextval('public.client_file_invoices_id_seq'::regclass);

ALTER TABLE ONLY public.client_files ALTER COLUMN id SET DEFAULT nextval('public.client_files_id_seq'::regclass);

ALTER TABLE ONLY public.client_journey_stages ALTER COLUMN id SET DEFAULT nextval('public.client_journey_stages_id_seq'::regclass);

ALTER TABLE ONLY public.client_material_returns ALTER COLUMN id SET DEFAULT nextval('public.client_material_returns_id_seq'::regclass);

ALTER TABLE ONLY public.client_materials ALTER COLUMN id SET DEFAULT nextval('public.client_materials_id_seq'::regclass);

ALTER TABLE ONLY public.clients ALTER COLUMN id SET DEFAULT nextval('public.clients_id_seq'::regclass);

ALTER TABLE ONLY public.contract_attachments ALTER COLUMN id SET DEFAULT nextval('public.contract_attachments_id_seq'::regclass);

ALTER TABLE ONLY public.contract_payment_schedules ALTER COLUMN id SET DEFAULT nextval('public.contract_payment_schedules_id_seq'::regclass);

ALTER TABLE ONLY public.contracts ALTER COLUMN id SET DEFAULT nextval('public.contracts_id_seq'::regclass);

ALTER TABLE ONLY public.cost_centers ALTER COLUMN id SET DEFAULT nextval('public.cost_centers_id_seq'::regclass);

ALTER TABLE ONLY public.credit_notes ALTER COLUMN id SET DEFAULT nextval('public.credit_notes_id_seq'::regclass);

ALTER TABLE ONLY public.crm_auto_assignments ALTER COLUMN id SET DEFAULT nextval('public.crm_auto_assignments_id_seq'::regclass);

ALTER TABLE ONLY public.crm_options ALTER COLUMN id SET DEFAULT nextval('public.crm_options_id_seq'::regclass);

ALTER TABLE ONLY public.crm_teams ALTER COLUMN id SET DEFAULT nextval('public.crm_teams_id_seq'::regclass);

ALTER TABLE ONLY public.currencies ALTER COLUMN id SET DEFAULT nextval('public.currencies_id_seq'::regclass);

ALTER TABLE ONLY public.custodies ALTER COLUMN id SET DEFAULT nextval('public.custodies_id_seq'::regclass);

ALTER TABLE ONLY public.custody_documents ALTER COLUMN id SET DEFAULT nextval('public.custody_documents_id_seq'::regclass);

ALTER TABLE ONLY public.custody_expenses ALTER COLUMN id SET DEFAULT nextval('public.custody_expenses_id_seq'::regclass);

ALTER TABLE ONLY public.custody_renewals ALTER COLUMN id SET DEFAULT nextval('public.custody_renewals_id_seq'::regclass);

ALTER TABLE ONLY public.daily_work_sites ALTER COLUMN id SET DEFAULT nextval('public.daily_work_sites_id_seq'::regclass);

ALTER TABLE ONLY public.damage_records ALTER COLUMN id SET DEFAULT nextval('public.damage_records_id_seq'::regclass);

ALTER TABLE ONLY public.dashboard_daily_metrics ALTER COLUMN id SET DEFAULT nextval('public.dashboard_daily_metrics_id_seq'::regclass);

ALTER TABLE ONLY public.dashboard_daily_rollups ALTER COLUMN id SET DEFAULT nextval('public.dashboard_daily_rollups_id_seq'::regclass);

ALTER TABLE ONLY public.dashboard_event_feed ALTER COLUMN id SET DEFAULT nextval('public.dashboard_event_feed_id_seq'::regclass);

ALTER TABLE ONLY public.dashboard_snapshots ALTER COLUMN id SET DEFAULT nextval('public.dashboard_snapshots_id_seq'::regclass);

ALTER TABLE ONLY public.dashboard_summary_cache ALTER COLUMN id SET DEFAULT nextval('public.dashboard_summary_cache_id_seq'::regclass);

ALTER TABLE ONLY public.dashboard_user_work_counters ALTER COLUMN id SET DEFAULT nextval('public.dashboard_user_work_counters_id_seq'::regclass);

ALTER TABLE ONLY public.deals ALTER COLUMN id SET DEFAULT nextval('public.deals_id_seq'::regclass);

ALTER TABLE ONLY public.departments ALTER COLUMN id SET DEFAULT nextval('public.departments_id_seq'::regclass);

ALTER TABLE ONLY public.designations ALTER COLUMN id SET DEFAULT nextval('public.designations_id_seq'::regclass);

ALTER TABLE ONLY public.employee_documents ALTER COLUMN id SET DEFAULT nextval('public.employee_documents_id_seq'::regclass);

ALTER TABLE ONLY public.employee_performance ALTER COLUMN id SET DEFAULT nextval('public.employee_performance_id_seq'::regclass);

ALTER TABLE ONLY public.employee_shifts ALTER COLUMN id SET DEFAULT nextval('public.employee_shifts_id_seq'::regclass);

ALTER TABLE ONLY public.erp_brain_alerts ALTER COLUMN id SET DEFAULT nextval('public.erp_brain_alerts_id_seq'::regclass);

ALTER TABLE ONLY public.erp_brain_audit_runs ALTER COLUMN id SET DEFAULT nextval('public.erp_brain_audit_runs_id_seq'::regclass);

ALTER TABLE ONLY public.erp_brain_health_snapshots ALTER COLUMN id SET DEFAULT nextval('public.erp_brain_health_snapshots_id_seq'::regclass);

ALTER TABLE ONLY public.estimates ALTER COLUMN id SET DEFAULT nextval('public.estimates_id_seq'::regclass);

ALTER TABLE ONLY public.expenses ALTER COLUMN id SET DEFAULT nextval('public.expenses_id_seq'::regclass);

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);

ALTER TABLE ONLY public.fiscal_periods ALTER COLUMN id SET DEFAULT nextval('public.fiscal_periods_id_seq'::regclass);

ALTER TABLE ONLY public.forgot_password_requests ALTER COLUMN id SET DEFAULT nextval('public.forgot_password_requests_id_seq'::regclass);

ALTER TABLE ONLY public.government_invoices ALTER COLUMN id SET DEFAULT nextval('public.government_invoices_id_seq'::regclass);

ALTER TABLE ONLY public.inventory_items ALTER COLUMN id SET DEFAULT nextval('public.inventory_items_id_seq'::regclass);

ALTER TABLE ONLY public.inventory_transactions ALTER COLUMN id SET DEFAULT nextval('public.inventory_transactions_id_seq'::regclass);

ALTER TABLE ONLY public.invoice_attachments ALTER COLUMN id SET DEFAULT nextval('public.invoice_attachments_id_seq'::regclass);

ALTER TABLE ONLY public.invoices ALTER COLUMN id SET DEFAULT nextval('public.invoices_id_seq'::regclass);

ALTER TABLE ONLY public.job_applicant_status_logs ALTER COLUMN id SET DEFAULT nextval('public.job_applicant_status_logs_id_seq'::regclass);

ALTER TABLE ONLY public.job_applicants ALTER COLUMN id SET DEFAULT nextval('public.job_applicants_id_seq'::regclass);

ALTER TABLE ONLY public.job_openings ALTER COLUMN id SET DEFAULT nextval('public.job_openings_id_seq'::regclass);

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);

ALTER TABLE ONLY public.journal_entries ALTER COLUMN id SET DEFAULT nextval('public.journal_entries_id_seq'::regclass);

ALTER TABLE ONLY public.journal_entry_lines ALTER COLUMN id SET DEFAULT nextval('public.journal_entry_lines_id_seq'::regclass);

ALTER TABLE ONLY public.kpi_measurements ALTER COLUMN id SET DEFAULT nextval('public.kpi_measurements_id_seq'::regclass);

ALTER TABLE ONLY public.kpi_periods ALTER COLUMN id SET DEFAULT nextval('public.kpi_periods_id_seq'::regclass);

ALTER TABLE ONLY public.kpi_tasks ALTER COLUMN id SET DEFAULT nextval('public.kpi_tasks_id_seq'::regclass);

ALTER TABLE ONLY public.kpis ALTER COLUMN id SET DEFAULT nextval('public.kpis_id_seq'::regclass);

ALTER TABLE ONLY public.landing_about_settings ALTER COLUMN id SET DEFAULT nextval('public.landing_about_settings_id_seq'::regclass);

ALTER TABLE ONLY public.landing_contacts ALTER COLUMN id SET DEFAULT nextval('public.landing_contacts_id_seq'::regclass);

ALTER TABLE ONLY public.landing_feature_items ALTER COLUMN id SET DEFAULT nextval('public.landing_feature_items_id_seq'::regclass);

ALTER TABLE ONLY public.landing_footer_settings ALTER COLUMN id SET DEFAULT nextval('public.landing_footer_settings_id_seq'::regclass);

ALTER TABLE ONLY public.landing_process_steps ALTER COLUMN id SET DEFAULT nextval('public.landing_process_steps_id_seq'::regclass);

ALTER TABLE ONLY public.landing_stat_section_settings ALTER COLUMN id SET DEFAULT nextval('public.landing_stat_section_settings_id_seq'::regclass);

ALTER TABLE ONLY public.landing_stats ALTER COLUMN id SET DEFAULT nextval('public.landing_stats_id_seq'::regclass);

ALTER TABLE ONLY public.landing_trust_settings ALTER COLUMN id SET DEFAULT nextval('public.landing_trust_settings_id_seq'::regclass);

ALTER TABLE ONLY public.landing_trusted_partners ALTER COLUMN id SET DEFAULT nextval('public.landing_trusted_partners_id_seq'::regclass);

ALTER TABLE ONLY public.lead_pipelines ALTER COLUMN id SET DEFAULT nextval('public.lead_pipelines_id_seq'::regclass);

ALTER TABLE ONLY public.lead_statuses ALTER COLUMN id SET DEFAULT nextval('public.lead_statuses_id_seq'::regclass);

ALTER TABLE ONLY public.lead_sub_statuses ALTER COLUMN id SET DEFAULT nextval('public.lead_sub_statuses_id_seq'::regclass);

ALTER TABLE ONLY public.leave_balances ALTER COLUMN id SET DEFAULT nextval('public.leave_balances_id_seq'::regclass);

ALTER TABLE ONLY public.leave_types ALTER COLUMN id SET DEFAULT nextval('public.leave_types_id_seq'::regclass);

ALTER TABLE ONLY public.leaves ALTER COLUMN id SET DEFAULT nextval('public.leaves_id_seq'::regclass);

ALTER TABLE ONLY public.liabilities ALTER COLUMN id SET DEFAULT nextval('public.liabilities_id_seq'::regclass);

ALTER TABLE ONLY public.liability_payments ALTER COLUMN id SET DEFAULT nextval('public.liability_payments_id_seq'::regclass);

ALTER TABLE ONLY public.medical_insurance_plans ALTER COLUMN id SET DEFAULT nextval('public.medical_insurance_plans_id_seq'::regclass);

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);

ALTER TABLE ONLY public.module_settings ALTER COLUMN id SET DEFAULT nextval('public.module_settings_id_seq'::regclass);

ALTER TABLE ONLY public.observability_error_logs ALTER COLUMN id SET DEFAULT nextval('public.observability_error_logs_id_seq'::regclass);

ALTER TABLE ONLY public.observability_metrics_snapshots ALTER COLUMN id SET DEFAULT nextval('public.observability_metrics_snapshots_id_seq'::regclass);

ALTER TABLE ONLY public.observability_system_alerts ALTER COLUMN id SET DEFAULT nextval('public.observability_system_alerts_id_seq'::regclass);

ALTER TABLE ONLY public.overtime_requests ALTER COLUMN id SET DEFAULT nextval('public.overtime_requests_id_seq'::regclass);

ALTER TABLE ONLY public.payments ALTER COLUMN id SET DEFAULT nextval('public.payments_id_seq'::regclass);

ALTER TABLE ONLY public.payroll_schema ALTER COLUMN id SET DEFAULT nextval('public.payroll_schema_id_seq'::regclass);

ALTER TABLE ONLY public.penalties ALTER COLUMN id SET DEFAULT nextval('public.penalties_id_seq'::regclass);

ALTER TABLE ONLY public.penalty_types ALTER COLUMN id SET DEFAULT nextval('public.penalty_types_id_seq'::regclass);

ALTER TABLE ONLY public.permission_requests ALTER COLUMN id SET DEFAULT nextval('public.permission_requests_id_seq'::regclass);

ALTER TABLE ONLY public.permissions ALTER COLUMN id SET DEFAULT nextval('public.permissions_id_seq'::regclass);

ALTER TABLE ONLY public.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass);

ALTER TABLE ONLY public.petty_cashes ALTER COLUMN id SET DEFAULT nextval('public.petty_cashes_id_seq'::regclass);

ALTER TABLE ONLY public.platform_brands ALTER COLUMN id SET DEFAULT nextval('public.platform_brands_id_seq'::regclass);

ALTER TABLE ONLY public.price_quotes ALTER COLUMN id SET DEFAULT nextval('public.price_quotes_id_seq'::regclass);

ALTER TABLE ONLY public.progress_claims ALTER COLUMN id SET DEFAULT nextval('public.progress_claims_id_seq'::regclass);

ALTER TABLE ONLY public.project_attachments ALTER COLUMN id SET DEFAULT nextval('public.project_attachments_id_seq'::regclass);

ALTER TABLE ONLY public.project_boqs ALTER COLUMN id SET DEFAULT nextval('public.project_boqs_id_seq'::regclass);

ALTER TABLE ONLY public.project_chat_messages ALTER COLUMN id SET DEFAULT nextval('public.project_chat_messages_id_seq'::regclass);

ALTER TABLE ONLY public.project_chat_participant_states ALTER COLUMN id SET DEFAULT nextval('public.project_chat_participant_states_id_seq'::regclass);

ALTER TABLE ONLY public.project_design_stages ALTER COLUMN id SET DEFAULT nextval('public.project_design_stages_id_seq'::regclass);

ALTER TABLE ONLY public.project_user ALTER COLUMN id SET DEFAULT nextval('public.project_user_id_seq'::regclass);

ALTER TABLE ONLY public.projects ALTER COLUMN id SET DEFAULT nextval('public.projects_id_seq'::regclass);

ALTER TABLE ONLY public.proposals ALTER COLUMN id SET DEFAULT nextval('public.proposals_id_seq'::regclass);

ALTER TABLE ONLY public.push_subscriptions ALTER COLUMN id SET DEFAULT nextval('public.push_subscriptions_id_seq'::regclass);

ALTER TABLE ONLY public.qr_codes ALTER COLUMN id SET DEFAULT nextval('public.qr_codes_id_seq'::regclass);

ALTER TABLE ONLY public.reconciliations ALTER COLUMN id SET DEFAULT nextval('public.reconciliations_id_seq'::regclass);

ALTER TABLE ONLY public.request_approvals ALTER COLUMN id SET DEFAULT nextval('public.request_approvals_id_seq'::regclass);

ALTER TABLE ONLY public.resource_articles ALTER COLUMN id SET DEFAULT nextval('public.resource_articles_id_seq'::regclass);

ALTER TABLE ONLY public.roadmap_milestones ALTER COLUMN id SET DEFAULT nextval('public.roadmap_milestones_id_seq'::regclass);

ALTER TABLE ONLY public.roadmap_phases ALTER COLUMN id SET DEFAULT nextval('public.roadmap_phases_id_seq'::regclass);

ALTER TABLE ONLY public.roadmap_task_assignees ALTER COLUMN id SET DEFAULT nextval('public.roadmap_task_assignees_id_seq'::regclass);

ALTER TABLE ONLY public.roadmap_tasks ALTER COLUMN id SET DEFAULT nextval('public.roadmap_tasks_id_seq'::regclass);

ALTER TABLE ONLY public.roadmaps ALTER COLUMN id SET DEFAULT nextval('public.roadmaps_id_seq'::regclass);

ALTER TABLE ONLY public.role_permission ALTER COLUMN id SET DEFAULT nextval('public.role_permission_id_seq'::regclass);

ALTER TABLE ONLY public.roles ALTER COLUMN id SET DEFAULT nextval('public.roles_id_seq'::regclass);

ALTER TABLE ONLY public.salaries ALTER COLUMN id SET DEFAULT nextval('public.salaries_id_seq'::regclass);

ALTER TABLE ONLY public.salary_adjustment_requests ALTER COLUMN id SET DEFAULT nextval('public.salary_adjustment_requests_id_seq'::regclass);

ALTER TABLE ONLY public.salary_advance_postponements ALTER COLUMN id SET DEFAULT nextval('public.salary_advance_postponements_id_seq'::regclass);

ALTER TABLE ONLY public.salary_advance_requests ALTER COLUMN id SET DEFAULT nextval('public.salary_advance_requests_id_seq'::regclass);

ALTER TABLE ONLY public.settlement_entries ALTER COLUMN id SET DEFAULT nextval('public.settlement_entries_id_seq'::regclass);

ALTER TABLE ONLY public.shifts ALTER COLUMN id SET DEFAULT nextval('public.shifts_id_seq'::regclass);

ALTER TABLE ONLY public.short_leave_requests ALTER COLUMN id SET DEFAULT nextval('public.short_leave_requests_id_seq'::regclass);

ALTER TABLE ONLY public.site_contact_infos ALTER COLUMN id SET DEFAULT nextval('public.site_contact_infos_id_seq'::regclass);

ALTER TABLE ONLY public.site_services ALTER COLUMN id SET DEFAULT nextval('public.site_services_id_seq'::regclass);

ALTER TABLE ONLY public.stock_count_lines ALTER COLUMN id SET DEFAULT nextval('public.stock_count_lines_id_seq'::regclass);

ALTER TABLE ONLY public.stock_counts ALTER COLUMN id SET DEFAULT nextval('public.stock_counts_id_seq'::regclass);

ALTER TABLE ONLY public.stock_movements ALTER COLUMN id SET DEFAULT nextval('public.stock_movements_id_seq'::regclass);

ALTER TABLE ONLY public.supplier_invoices ALTER COLUMN id SET DEFAULT nextval('public.supplier_invoices_id_seq'::regclass);

ALTER TABLE ONLY public.supplier_payments ALTER COLUMN id SET DEFAULT nextval('public.supplier_payments_id_seq'::regclass);

ALTER TABLE ONLY public.suppliers ALTER COLUMN id SET DEFAULT nextval('public.suppliers_id_seq'::regclass);

ALTER TABLE ONLY public.supply_orders ALTER COLUMN id SET DEFAULT nextval('public.supply_orders_id_seq'::regclass);

ALTER TABLE ONLY public.system_settings ALTER COLUMN id SET DEFAULT nextval('public.system_settings_id_seq'::regclass);

ALTER TABLE ONLY public.tags ALTER COLUMN id SET DEFAULT nextval('public.tags_id_seq'::regclass);

ALTER TABLE ONLY public.task_activities ALTER COLUMN id SET DEFAULT nextval('public.task_activities_id_seq'::regclass);

ALTER TABLE ONLY public.task_attachments ALTER COLUMN id SET DEFAULT nextval('public.task_attachments_id_seq'::regclass);

ALTER TABLE ONLY public.task_comment_attachments ALTER COLUMN id SET DEFAULT nextval('public.task_comment_attachments_id_seq'::regclass);

ALTER TABLE ONLY public.task_comments ALTER COLUMN id SET DEFAULT nextval('public.task_comments_id_seq'::regclass);

ALTER TABLE ONLY public.task_dependencies ALTER COLUMN id SET DEFAULT nextval('public.task_dependencies_id_seq'::regclass);

ALTER TABLE ONLY public.task_subtask_attachments ALTER COLUMN id SET DEFAULT nextval('public.task_subtask_attachments_id_seq'::regclass);

ALTER TABLE ONLY public.task_subtasks ALTER COLUMN id SET DEFAULT nextval('public.task_subtasks_id_seq'::regclass);

ALTER TABLE ONLY public.task_tag ALTER COLUMN id SET DEFAULT nextval('public.task_tag_id_seq'::regclass);

ALTER TABLE ONLY public.tasks ALTER COLUMN id SET DEFAULT nextval('public.tasks_id_seq'::regclass);

ALTER TABLE ONLY public.tenant_role_work_counters ALTER COLUMN id SET DEFAULT nextval('public.tenant_role_work_counters_id_seq'::regclass);

ALTER TABLE ONLY public.tenant_work_counters ALTER COLUMN id SET DEFAULT nextval('public.tenant_work_counters_id_seq'::regclass);

ALTER TABLE ONLY public.tenants ALTER COLUMN id SET DEFAULT nextval('public.tenants_id_seq'::regclass);

ALTER TABLE ONLY public.ticket_messages ALTER COLUMN id SET DEFAULT nextval('public.ticket_messages_id_seq'::regclass);

ALTER TABLE ONLY public.tickets ALTER COLUMN id SET DEFAULT nextval('public.tickets_id_seq'::regclass);

ALTER TABLE ONLY public.timesheets ALTER COLUMN id SET DEFAULT nextval('public.timesheets_id_seq'::regclass);

ALTER TABLE ONLY public.training_courses ALTER COLUMN id SET DEFAULT nextval('public.training_courses_id_seq'::regclass);

ALTER TABLE ONLY public.training_nominations ALTER COLUMN id SET DEFAULT nextval('public.training_nominations_id_seq'::regclass);

ALTER TABLE ONLY public.trip_section_fields ALTER COLUMN id SET DEFAULT nextval('public.trip_section_fields_id_seq'::regclass);

ALTER TABLE ONLY public.trip_sections ALTER COLUMN id SET DEFAULT nextval('public.trip_sections_id_seq'::regclass);

ALTER TABLE ONLY public.trips ALTER COLUMN id SET DEFAULT nextval('public.trips_id_seq'::regclass);

ALTER TABLE ONLY public.user_invites ALTER COLUMN id SET DEFAULT nextval('public.user_invites_id_seq'::regclass);

ALTER TABLE ONLY public.user_permission_overrides ALTER COLUMN id SET DEFAULT nextval('public.user_permission_overrides_id_seq'::regclass);

ALTER TABLE ONLY public.user_role ALTER COLUMN id SET DEFAULT nextval('public.user_role_id_seq'::regclass);

ALTER TABLE ONLY public.user_security_events ALTER COLUMN id SET DEFAULT nextval('public.user_security_events_id_seq'::regclass);

ALTER TABLE ONLY public.user_security_profiles ALTER COLUMN id SET DEFAULT nextval('public.user_security_profiles_id_seq'::regclass);

ALTER TABLE ONLY public.user_sessions ALTER COLUMN id SET DEFAULT nextval('public.user_sessions_id_seq'::regclass);

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);

ALTER TABLE ONLY public.vehicles ALTER COLUMN id SET DEFAULT nextval('public.vehicles_id_seq'::regclass);

ALTER TABLE ONLY public.voucher_attachments ALTER COLUMN id SET DEFAULT nextval('public.voucher_attachments_id_seq'::regclass);

ALTER TABLE ONLY public.vouchers ALTER COLUMN id SET DEFAULT nextval('public.vouchers_id_seq'::regclass);

ALTER TABLE ONLY public.warehouses ALTER COLUMN id SET DEFAULT nextval('public.warehouses_id_seq'::regclass);

ALTER TABLE ONLY public.work_sites ALTER COLUMN id SET DEFAULT nextval('public.work_sites_id_seq'::regclass);

ALTER TABLE ONLY public.workflow_stages ALTER COLUMN id SET DEFAULT nextval('public.workflow_stages_id_seq'::regclass);

COPY public.account_analyses (id, tenant_id, account_id, parent_id, name, created_at, updated_at) FROM stdin;
\.

COPY public.account_balances (id, account_id, fiscal_period_id, debit_balance, credit_balance, net_balance, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.ai_brain_alerts (id, category, severity, title, message, meta, source, resolved_at, resolved_by, created_at, updated_at) FROM stdin;
\.

COPY public.api_refresh_tokens (id, user_id, personal_access_token_id, token_hash, expires_at, revoked_at, last_used_at, created_at, updated_at) FROM stdin;
\.

COPY public.appreciations (id, user_id, award_type_id, award_name, description, value, award_date, awarded_by, achievement, notes, certificate_path, is_public, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.article_leads (id, resource_article_id, name, email, phone, message, source_url, created_at, updated_at) FROM stdin;
\.

COPY public.asset_additions (id, asset_id, added_on, amount, description, user_id, created_at, updated_at) FROM stdin;
\.

COPY public.asset_custody_logs (id, asset_id, user_id, performed_by, action, notes, created_at, updated_at) FROM stdin;
\.

COPY public.asset_depreciations (id, asset_id, period, amount, journal_entry_id, created_at, updated_at) FROM stdin;
\.

COPY public.assets (id, inventory_item_id, asset_tag, serial_number, condition, status, assigned_to, assigned_at, location, notes, created_at, updated_at, deleted_at, tenant_id, purchase_price, scrap_value, depreciation_method, useful_life_months, depreciation_start_date, place) FROM stdin;
\.

COPY public.attendance_logs (id, user_id, date, check_in_at, check_out_at, check_in_lat, check_in_lng, check_out_lat, check_out_lng, work_from, notes, created_at, updated_at, tenant_id, check_in_accuracy, check_out_accuracy) FROM stdin;
\.

COPY public.attendance_requests (id, user_id, attendance_id, date, requested_check_in, requested_check_out, reason, request_type, status, approved_by, approved_at, rejection_reason, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.attendances (id, user_id, date, check_in, check_out, total_hours, overtime_minutes, status, is_late, late_minutes, is_early_leave, early_leave_minutes, work_from, notes, check_in_ip, check_out_ip, check_in_location, check_out_location, created_at, updated_at, deleted_at, check_in_lat, check_in_lng, check_out_lat, check_out_lng, tenant_id, locations) FROM stdin;
\.

COPY public.audit_logs (id, model_type, model_id, action, user_id, old_values, new_values, description, ip_address, user_agent, created_at, updated_at, tenant_id, user_name) FROM stdin;
\.

COPY public.auth_audit_logs (id, user_id, personal_access_token_id, api_refresh_token_id, action, ip_address, user_agent_hash, user_agent_excerpt, metadata, created_at, risk_level, risk_score, risk_signals) FROM stdin;
\.

COPY public.autonomous_system_alerts (id, severity, category, title, description, context, status, resolved_at, resolved_by, created_at, updated_at) FROM stdin;
\.

COPY public.autonomous_system_config (id, key, value, meta, created_at, updated_at) FROM stdin;
\.

COPY public.autonomous_system_insights (id, type, module, title, summary, data, priority, generated_at, created_at, updated_at) FROM stdin;
\.

COPY public.autonomous_system_metrics (id, category, name, value, meta, measured_at, created_at, updated_at) FROM stdin;
\.

COPY public.autonomous_system_repair_logs (id, action, target_type, target_id, description, before, after, success, triggered_by_alert_id, created_at, updated_at) FROM stdin;
\.

COPY public.award_types (id, name, name_ar, description, type, default_amount, icon, color, is_active, created_at, updated_at, tenant_id) FROM stdin;
1	Employee of the Month	موظف الشهر	تقدير شهري للتميز في الأداء	recognition	0.00	tabler-star	#F59E0B	t	2027-01-01 05:54:14	2027-01-01 05:54:14	1
2	Excellence Award	جائزة التميز	إنجاز استثنائي أو مشروع مميز	achievement	500.00	tabler-award	#7367F0	t	2027-01-01 05:54:14	2027-01-01 05:54:14	1
3	Performance Bonus	مكافأة أداء	حافز مالي مرتبط بالأهداف	bonus	1000.00	tabler-currency-pound	#28C76F	t	2027-01-01 05:54:14	2027-01-01 05:54:14	1
4	Thank You Recognition	شكر وتقدير	تقدير غير مالي	recognition	0.00	tabler-heart	#EA5455	t	2027-01-01 05:54:14	2027-01-01 05:54:14	1
\.

COPY public.bank_accounts (id, account_name, bank_name, account_number, iban, swift_code, currency, balance, opening_balance, status, opening_date, closing_date, notes, created_by, created_at, updated_at, deleted_at, account_id, tenant_id, kind, branch_id) FROM stdin;
\.

COPY public.bank_instrument_movements (id, tenant_id, bank_instrument_id, type, amount, exchange_rate, due_date, posted_on, bank_account_id, notes, created_by, created_at, updated_at, account_id) FROM stdin;
\.

COPY public.bank_instruments (id, tenant_id, kind, type, number, bank_name, bank_account_id, beneficiary, supplier_id, project_id, amount, currency, exchange_rate, start_date, end_date, due_date, status, documents, notes, created_by, created_at, updated_at, deleted_at, bank_contact) FROM stdin;
\.

COPY public.bank_statement_lines (id, reconciliation_id, line_date, description, reference, amount, journal_entry_line_id, created_at, updated_at) FROM stdin;
\.

COPY public.blog_section_settings (id, is_visible, section_label, section_description, created_at, updated_at) FROM stdin;
\.

COPY public.branches (id, name, code, description, address, phone, email, manager_name, manager_id, is_active, notes, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.budgets (id, tenant_id, type, year, quarter, project_id, account_id, amount, variance_reason, created_at, updated_at, status, approved_by, approved_at, deleted_at) FROM stdin;
\.

COPY public.cache (key, value, expiration) FROM stdin;
\.

COPY public.cache_locks (key, owner, expiration) FROM stdin;
\.

COPY public.calendar_events (id, title, description, type, start_date, end_date, color, all_day, location, user_id, attendees, notes, is_recurring, recurrence_pattern, recurrence_end_date, is_public, created_at, updated_at, deleted_at, tenant_id, client_document_id, meeting_type) FROM stdin;
\.

COPY public.cash_transfers (id, tenant_id, from_bank_account_id, to_bank_account_id, amount, transfer_date, reference, notes, created_by, created_at, updated_at, deleted_at, project_id, cost_center_id) FROM stdin;
\.

COPY public.chart_of_accounts (id, account_code, account_name, account_type, parent_account_id, description, is_active, level, full_path, opening_balance, current_balance, created_at, updated_at, normal_balance, category, tenant_id, accepts_costs, activity_type, cost_center_policy, analysis_type, statement_impact, activity_type_other, system_key, branch_id, deleted_at) FROM stdin;
1	1100	النقدية	assets	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	f	operating	optional	general	balance_sheet	\N	\N	\N	\N
2	1200	العملاء / الذمم المدينة	assets	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	f	operating	optional	general	balance_sheet	\N	\N	\N	\N
3	1300	عهدة موظفين / سلف	assets	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	f	operating	optional	general	balance_sheet	\N	\N	\N	\N
4	1400	المخزون	assets	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	f	operating	optional	general	balance_sheet	\N	\N	\N	\N
5	2100	الموردين / الذمم الدائنة	liabilities	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Credit	\N	1	f	operating	optional	general	balance_sheet	\N	\N	\N	\N
6	2400	التأمينات الاجتماعية والطبية المستحقة	liabilities	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Credit	\N	1	f	operating	optional	general	balance_sheet	\N	\N	\N	\N
7	3100	حقوق الملكية	equity	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Credit	\N	1	f	financing	optional	general	balance_sheet	\N	\N	\N	\N
8	4100	إيرادات المبيعات	revenue	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Credit	\N	1	f	operating	optional	general	income_statement	\N	\N	\N	\N
9	5100	مصروف الرواتب	expenses	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	t	operating	optional	general	income_statement	\N	\N	\N	\N
10	5200	مصروفات عامة	expenses	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	t	operating	optional	general	income_statement	\N	\N	\N	\N
11	5400	تكلفة مواد المشاريع	expenses	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	t	operating	optional	general	income_statement	\N	\N	\N	\N
12	5300	مصروف النقل والمواصلات	expenses	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	t	operating	optional	general	income_statement	\N	\N	\N	\N
13	5800	حصة صاحب العمل في التأمينات	expenses	\N	\N	t	1	\N	0.00	0.00	2027-01-01 05:54:14	2027-01-01 05:54:14	Debit	\N	1	t	operating	optional	general	income_statement	\N	\N	\N	\N
\.

COPY public.cheques (id, tenant_id, direction, number, bank_name, bank_account_id, amount, issue_date, due_date, status, client_id, invoice_id, supplier_id, party_name, account_id, payment_id, supplier_payment_id, settled_at, notes, created_by, created_at, updated_at, deleted_at, project_id, cost_center_id) FROM stdin;
\.

COPY public.client_activities (id, client_id, user_id, action, subject_type, subject_id, description, old_value, new_value, created_at, tenant_id) FROM stdin;
\.

COPY public.client_assignments (id, tenant_id, client_id, stage, user_id, assigned_at, completed_at, meta, created_at, updated_at) FROM stdin;
\.

COPY public.client_boq_items (id, client_boq_id, group_no, group_name, code, description, unit, qty, unit_price, sort, created_at, updated_at, sub_statement, notes, extra) FROM stdin;
\.

COPY public.client_boqs (id, tenant_id, client_id, number, issued_at, status, admin_pct, vat_pct, discount, supervision_pct, notes, created_at, updated_at) FROM stdin;
\.

COPY public.client_documents (id, client_id, name, filename, original_filename, file_path, file_size, mime_type, file_type, uploaded_by, notes, created_at, updated_at, tenant_id, renew_at, renewal_title, renewal_description, renewal_week_before_notified_at, renewal_due_notified_at, calendar_event_id, review_status, review_note, reviewed_by, reviewed_at) FROM stdin;
\.

COPY public.client_file_invoice_payments (id, client_file_invoice_id, client_file_id, payment_number, amount, payment_date, payment_method, reference_number, notes, created_by, tenant_id, journal_entry_id, created_at, updated_at, deleted_at, custody_id, cost_center_id, bank_account_id) FROM stdin;
\.

COPY public.client_file_invoices (id, client_file_id, invoice_number, fees_total, honorarium_total, total_amount, status, invoice_date, due_date, notes, created_by, tenant_id, sent_at, paid_at, created_at, updated_at, deleted_at, paid_amount) FROM stdin;
\.

COPY public.client_files (id, file_number, client_id, legal_entity, ats, period, work_code, qm, activity, client_phone, phone_number, funder_name, funder_address, mailing_address, declaration_signature, card_number, notes, created_by, created_at, updated_at, deleted_at, tenant_id, honorarium_amount, honorarium_set_by, honorarium_set_at, honorarium_set_by_user_id, honorarium_notes, renewal_date, renewal_title, renewal_notes, renewal_calendar_event_id, renewal_week_before_notified_at, renewal_due_notified_at, branch_id) FROM stdin;
\.

COPY public.client_helpers (client_id, user_id) FROM stdin;
\.

COPY public.client_journey_stages (id, tenant_id, client_id, stage, completed_at, note, created_at, updated_at) FROM stdin;
\.

COPY public.client_material_returns (id, tenant_id, client_id, client_material_id, name, unit, type, quantity, warehouse_id, user_id, note, request_qty, available_cut, unlinked_supply_order_id, created_at, updated_at, project_id) FROM stdin;
\.

COPY public.client_materials (id, tenant_id, client_id, name, spec, quantity, unit, availability, available_qty, supply_order_id, note, created_at, updated_at, reserved_qty, warehouse_id, ordered_qty, delivered_qty, project_id) FROM stdin;
\.

COPY public.clients (id, name, company, activity_type, email, phone, address, website, tax_number, status, notes, created_at, updated_at, deleted_at, tenant_id, follow_up_at, sort_order, branch_id, lead_status_id, is_qualified, qualified_at, qualified_by, assigned_to, source, project_names, loss_reason, priority, lead_sub_status_id, whatsapp, facebook, instagram, unit_type, unit_location, unit_finishing, unit_area, visit_location, custom_fields, stage_overrides) FROM stdin;
\.

COPY public.contract_attachments (id, contract_id, filename, original_filename, file_path, file_size, mime_type, uploaded_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.contract_payment_schedules (id, tenant_id, contract_id, title, percentage, amount, due_date, milestone, status, sort_order, created_at, updated_at, deleted_at) FROM stdin;
\.

COPY public.contracts (id, contract_number, subject, client_id, type, value, currency, start_date, end_date, status, description, terms, created_by, created_at, updated_at, deleted_at, title, location_link, party_type, party_id, party_name, tenant_id, location_type, location_id, price_quote_id, execution_type, fee_percent, project_id, boq_document) FROM stdin;
\.

COPY public.cost_centers (id, tenant_id, code, name, project_id, is_active, created_at, updated_at, sub_statements, expense_types, spend_parties, branch_id, deleted_at) FROM stdin;
\.

COPY public.credit_notes (id, credit_note_number, invoice_id, client_id, client_name, invoice_number, amount, currency, status, issue_date, reason, description, created_by, approved_by, approved_at, rejected_at, rejection_reason, created_at, updated_at, deleted_at, tenant_id, exchange_rate) FROM stdin;
\.

COPY public.crm_auto_assignments (id, tenant_id, enabled, team_ids, user_ids, turn, created_at, updated_at) FROM stdin;
\.

COPY public.crm_options (id, tenant_id, type, name, sort_order, is_active, created_at, updated_at) FROM stdin;
1	1	lead_source	علاقات	1	t	2027-01-01 05:54:08	2027-01-01 05:54:08
2	1	lead_source	سوشيال ميديا	2	t	2027-01-01 05:54:08	2027-01-01 05:54:08
3	1	lead_source	حملة	3	t	2027-01-01 05:54:08	2027-01-01 05:54:08
4	1	lead_source	الموقع الإلكتروني	4	t	2027-01-01 05:54:08	2027-01-01 05:54:08
5	1	lead_source	أخرى	5	t	2027-01-01 05:54:08	2027-01-01 05:54:08
6	1	loss_reason	السعر مرتفع	1	t	2027-01-01 05:54:08	2027-01-01 05:54:08
7	1	loss_reason	اختار منافسًا	2	t	2027-01-01 05:54:08	2027-01-01 05:54:08
8	1	loss_reason	لا توجد ميزانية	3	t	2027-01-01 05:54:08	2027-01-01 05:54:08
9	1	loss_reason	تأجيل المشروع	4	t	2027-01-01 05:54:08	2027-01-01 05:54:08
10	1	loss_reason	لا يوجد رد	5	t	2027-01-01 05:54:08	2027-01-01 05:54:08
11	1	activity_type	مكالمة	1	t	2027-01-01 05:54:08	2027-01-01 05:54:08
12	1	activity_type	واتساب	2	t	2027-01-01 05:54:08	2027-01-01 05:54:08
13	1	activity_type	بريد إلكتروني	3	t	2027-01-01 05:54:08	2027-01-01 05:54:08
14	1	activity_type	زيارة	4	t	2027-01-01 05:54:08	2027-01-01 05:54:08
15	1	meeting_type	اجتماع تعريفي	1	t	2027-01-01 05:54:08	2027-01-01 05:54:08
16	1	meeting_type	معاينة موقع	2	t	2027-01-01 05:54:08	2027-01-01 05:54:08
17	1	meeting_type	مراجعة تصميم	3	t	2027-01-01 05:54:08	2027-01-01 05:54:08
18	1	meeting_type	مناقشة عرض سعر	4	t	2027-01-01 05:54:08	2027-01-01 05:54:08
19	1	priority	منخفضة	1	t	2027-01-01 05:54:08	2027-01-01 05:54:08
20	1	priority	متوسطة	2	t	2027-01-01 05:54:08	2027-01-01 05:54:08
21	1	priority	عالية	3	t	2027-01-01 05:54:08	2027-01-01 05:54:08
22	1	priority	عاجلة	4	t	2027-01-01 05:54:08	2027-01-01 05:54:08
23	1	lead_source	فيسبوك	6	t	2027-01-01 05:54:08	2027-01-01 05:54:08
24	1	lead_source	إنستغرام	7	t	2027-01-01 05:54:08	2027-01-01 05:54:08
25	1	lead_source	واتساب	8	t	2027-01-01 05:54:08	2027-01-01 05:54:08
26	1	lead_source	مكالمة	9	t	2027-01-01 05:54:08	2027-01-01 05:54:08
27	1	lead_source	إحالة	10	t	2027-01-01 05:54:08	2027-01-01 05:54:08
28	1	lead_source	الحملات	11	t	2027-01-01 05:54:08	2027-01-01 05:54:08
29	1	lead_source	إدخال يدوي	12	t	2027-01-01 05:54:08	2027-01-01 05:54:08
30	1	loss_reason	إمكانيات ضعيفة	6	t	2027-01-01 05:54:08	2027-01-01 05:54:08
31	1	loss_reason	تاريخ التسليم	7	t	2027-01-01 05:54:08	2027-01-01 05:54:08
32	1	loss_reason	المنطقة	8	t	2027-01-01 05:54:08	2027-01-01 05:54:08
33	1	loss_reason	طلب غير مناسب	9	t	2027-01-01 05:54:08	2027-01-01 05:54:08
34	1	loss_reason	غير مهتم	10	t	2027-01-01 05:54:08	2027-01-01 05:54:08
35	1	loss_reason	تأجيل نهائي من العميل	11	t	2027-01-01 05:54:08	2027-01-01 05:54:08
36	1	loss_reason	خارج نطاق الخدمة	12	t	2027-01-01 05:54:08	2027-01-01 05:54:08
37	1	loss_reason	الرقم غلط	13	t	2027-01-01 05:54:08	2027-01-01 05:54:08
38	1	loss_reason	غير متاح دائمًا	14	t	2027-01-01 05:54:08	2027-01-01 05:54:08
39	1	loss_reason	تعاقد مع مكتب آخر	15	t	2027-01-01 05:54:08	2027-01-01 05:54:08
40	1	loss_reason	نظام السداد	16	t	2027-01-01 05:54:08	2027-01-01 05:54:08
41	1	loss_reason	التوقيت	17	t	2027-01-01 05:54:08	2027-01-01 05:54:08
42	1	loss_reason	عميل غير صالح	18	t	2027-01-01 05:54:08	2027-01-01 05:54:08
43	1	loss_reason	مكرر	19	t	2027-01-01 05:54:08	2027-01-01 05:54:08
44	1	loss_reason	أخرى	20	t	2027-01-01 05:54:08	2027-01-01 05:54:08
45	1	activity_type	رسالة نصية	5	t	2027-01-01 05:54:08	2027-01-01 05:54:08
46	1	activity_type	اجتماع	6	t	2027-01-01 05:54:08	2027-01-01 05:54:08
47	1	activity_type	معاينة	7	t	2027-01-01 05:54:08	2027-01-01 05:54:08
48	1	activity_type	متابعة	8	t	2027-01-01 05:54:08	2027-01-01 05:54:08
49	1	activity_type	إرسال خيارات	9	t	2027-01-01 05:54:08	2027-01-01 05:54:08
50	1	activity_type	متابعة رأي العميل	10	t	2027-01-01 05:54:08	2027-01-01 05:54:08
51	1	activity_type	أخرى	11	t	2027-01-01 05:54:08	2027-01-01 05:54:08
52	1	meeting_type	اجتماع بالمكتب	5	t	2027-01-01 05:54:08	2027-01-01 05:54:08
53	1	meeting_type	اجتماع أونلاين	6	t	2027-01-01 05:54:08	2027-01-01 05:54:08
54	1	meeting_type	أخرى	7	t	2027-01-01 05:54:08	2027-01-01 05:54:08
55	1	unit_type	شقة	1	t	2027-01-01 05:54:08	2027-01-01 05:54:08
56	1	unit_type	فيلا	2	t	2027-01-01 05:54:08	2027-01-01 05:54:08
57	1	unit_type	دوبلكس	3	t	2027-01-01 05:54:08	2027-01-01 05:54:08
58	1	unit_type	شاليه	4	t	2027-01-01 05:54:08	2027-01-01 05:54:08
59	1	unit_finishing	طوب أحمر	1	t	2027-01-01 05:54:08	2027-01-01 05:54:08
60	1	unit_finishing	محارة	2	t	2027-01-01 05:54:08	2027-01-01 05:54:08
61	1	unit_finishing	نصف تشطيب	3	t	2027-01-01 05:54:08	2027-01-01 05:54:08
62	1	unit_finishing	متشطبة	4	t	2027-01-01 05:54:08	2027-01-01 05:54:08
63	1	unit_finishing	تشطيب شركة	5	t	2027-01-01 05:54:08	2027-01-01 05:54:08
64	1	unit_finishing	رفع كفاءة	6	t	2027-01-01 05:54:08	2027-01-01 05:54:08
65	1	unit_finishing	تصميم	7	t	2027-01-01 05:54:08	2027-01-01 05:54:08
66	1	unit_finishing	تنفيذ	8	t	2027-01-01 05:54:08	2027-01-01 05:54:08
\.

COPY public.crm_team_user (crm_team_id, user_id) FROM stdin;
\.

COPY public.crm_teams (id, tenant_id, name, leader_id, is_active, created_at, updated_at) FROM stdin;
\.

COPY public.currencies (id, currency_name, currency_code, currency_symbol, currency_logo, exchange_rate, is_active, is_default, sort_order, created_at, updated_at, deleted_at) FROM stdin;
\.

COPY public.custodies (id, code, amount, employee_id, branch_id, purpose, notes, status, accountant_approved_by, accountant_approved_at, accountant_rejection_reason, admin_approved_by, admin_approved_at, admin_rejection_reason, settled_by_accountant, settled_by_manager, settled_at, total_expenses, remaining_amount, settlement_notes, deduct_from_project, created_by, created_at, updated_at, deleted_at, invoice_id, company_percentage, total_projects_amount, total_deducted_amount, client_debt_amount, client_debt_due_date, client_notified, client_notified_at, given_at, renewed_at, assigned_approver_id, tenant_id, client_file_id, client_id, cost_center_id, collected_amount, payment_method, bank_account_id) FROM stdin;
\.

COPY public.custody_documents (id, custody_id, custody_expense_id, type, file_path, file_name, mime_type, file_size, description, uploaded_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.custody_expenses (id, custody_id, amount, description, expense_date, notes, created_by, created_at, updated_at, deleted_at, type, billed_to_client, invoice_item_index, documents, expense_category, tenant_id, government_invoice_id, cost_center_id, payment_method, status, rejection_reason, approved_by, approved_at, journal_entry_id, account_id, analysis_id) FROM stdin;
\.

COPY public.custody_renewals (id, custody_id, renewed_at, amount_added, renewed_by, notes, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.daily_work_sites (id, tenant_id, user_id, work_site_id, date, created_at, updated_at) FROM stdin;
\.

COPY public.damage_records (id, tenant_id, item_id, warehouse_id, quantity, reason, notes, requires_approval, approved_at, approved_by, user_id, created_at, updated_at, project_id) FROM stdin;
\.

COPY public.dashboard_daily_metrics (id, tenant_id, stat_date, tasks_completed_count, invoices_created_count, invoices_total, payments_total, revenue_sum, created_at, updated_at) FROM stdin;
\.

COPY public.dashboard_daily_rollups (id, tenant_id, client_id, stat_date, invoices_created_count, invoices_created_total, payments_completed_sum, computed_at) FROM stdin;
\.

COPY public.dashboard_event_feed (id, tenant_id, type, entity_id, client_id, payload, created_at) FROM stdin;
\.

COPY public.dashboard_snapshots (id, tenant_id, snapshot_hash, payload, computed_at, dashboard_cache_version) FROM stdin;
\.

COPY public.dashboard_summary_cache (id, tenant_id, cache_key, payload, expires_at, created_at, updated_at) FROM stdin;
\.

COPY public.dashboard_user_work_counters (id, user_id, tenant_id, projects_total, projects_planning, projects_in_progress, projects_on_hold, projects_completed, projects_cancelled, tasks_total, tasks_todo, tasks_in_progress, tasks_review, tasks_completed, tasks_cancelled, contracts_total, contracts_draft, contracts_active, contracts_completed, contracts_cancelled, contracts_expired, contracts_active_value_sum, reconcile_version, reconciled_at, created_at, updated_at) FROM stdin;
\.

COPY public.deals (id, tenant_id, client_id, title, value, currency, stage, owner_id, expected_close_date, price_quote_id, contract_id, notes, created_by, created_at, updated_at, deleted_at) FROM stdin;
\.

COPY public.departments (id, name, code, description, color, icon, is_active, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.designations (id, name, name_ar, description, level, parent_id, employee_count, responsibilities, requirements, min_salary, max_salary, is_active, created_at, updated_at, deleted_at, tenant_id, role_id) FROM stdin;
1	Owner Secretary	سكرتيرة المالك	\N	junior	\N	0	\N	\N	\N	\N	t	2027-01-01 05:54:09	2027-01-01 05:54:09	\N	\N	6
2	3D Designer	مصمم 3D	\N	junior	\N	0	\N	\N	\N	\N	t	2027-01-01 05:54:09	2027-01-01 05:54:09	\N	\N	7
3	2D Designer	مصمم 2D	\N	junior	\N	0	\N	\N	\N	\N	t	2027-01-01 05:54:09	2027-01-01 05:54:09	\N	\N	8
4	Manager	مدير وحدة	\N	junior	\N	0	\N	\N	\N	\N	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N	11
5	Staff	موظف	\N	junior	\N	0	\N	\N	\N	\N	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N	13
6	Partner	شريك	\N	junior	\N	0	\N	\N	\N	\N	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N	16
\.

COPY public.employee_documents (id, tenant_id, user_id, document_type, name, filename, original_filename, file_path, file_size, mime_type, uploaded_by, notes, created_at, updated_at, deleted_at) FROM stdin;
\.

COPY public.employee_performance (id, user_id, year, month, performance_score, total_appreciations, attendance_percentage, late_count, leave_days, manager_feedback, reviewed_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.employee_shifts (id, user_id, shift_id, effective_from, effective_to, is_active, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.erp_brain_alerts (id, severity, category, title, message, source, context, action_url, resolved, resolved_at, resolved_by, created_at, updated_at) FROM stdin;
\.

COPY public.erp_brain_audit_runs (id, type, status, checks_passed, checks_failed, issues_fixed, results, errors, started_at, completed_at, created_at, updated_at) FROM stdin;
\.

COPY public.erp_brain_health_snapshots (id, status, api_requests_1h, api_errors_1h, slow_queries_1h, avg_response_ms, db_connection_time_ms, checks, meta, measured_at, created_at, updated_at) FROM stdin;
\.

COPY public.estimates (id, estimate_number, client_id, client_name, client_email, client_phone, client_address, items, subtotal, tax_rate, tax_amount, total, currency, status, estimate_date, expiry_date, description, notes, created_by, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.expenses (id, expense_number, category, description, amount, currency, status, expense_date, receipt_number, receipt_file, notes, created_by, approved_by, approved_at, rejected_at, rejection_reason, paid_by, paid_at, created_at, updated_at, deleted_at, fiscal_period_id, project_id, account_id, department_id, bank_account_id, payment_method, tenant_id, cost_center_id, analysis_id, supplier_id, exchange_rate) FROM stdin;
\.

COPY public.failed_jobs (id, uuid, connection, queue, payload, exception, failed_at) FROM stdin;
\.

COPY public.fiscal_periods (id, period_name, start_date, end_date, fiscal_year, period_number, status, closed_by, closed_at, notes, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.forgot_password_requests (id, email, full_name, phone, preferred_contact_method, notes, status, ip_address, user_agent, reviewed_at, reviewed_by, created_at, updated_at) FROM stdin;
\.

COPY public.government_invoices (id, invoice_number, government_entity, items, subtotal, tax_rate, tax_amount, total, currency, status, invoice_date, due_date, description, notes, created_by, created_at, updated_at, deleted_at, tenant_id, custody_id, custody_expense_id, employee_id, source) FROM stdin;
\.

COPY public.inventory_items (id, name, asset_tag, serial_number, description, category, brand, model, purchase_date, purchase_price, warranty_until, condition, status, assigned_to, assigned_at, location, notes, image, created_at, updated_at, deleted_at, quantity, depreciation_rate, tenant_id, warehouse_id, reserved_quantity, unit, is_asset, asset_group) FROM stdin;
\.

COPY public.inventory_transactions (id, item_id, transaction_type, quantity, previous_stock, new_stock, reference_type, reference_id, assigned_to, assigned_from, notes, user_id, transaction_date, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.invoice_attachments (id, invoice_id, filename, original_filename, file_path, file_size, mime_type, uploaded_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.invoices (id, invoice_number, client_id, client_name, client_email, client_phone, client_address, items, subtotal, tax_rate, tax_amount, total, currency, status, invoice_date, due_date, paid_date, description, notes, created_by, sent_at, created_at, updated_at, deleted_at, fiscal_period_id, contract_id, project_id, tenant_id, cost_center_id, progress_claim_id, is_tax_invoice, client_tax_number, client_commercial_register, retention_percent, retention_amount, seller, exchange_rate) FROM stdin;
\.

COPY public.job_applicant_status_logs (id, tenant_id, applicant_id, "from", "to", note, user_id, created_at) FROM stdin;
\.

COPY public.job_applicants (id, tenant_id, job_opening_id, name, phone, email, cv_path, notes, status, created_at, updated_at, date_of_birth, gender, marital_status, experience_years) FROM stdin;
\.

COPY public.job_batches (id, name, total_jobs, pending_jobs, failed_jobs, failed_job_ids, options, cancelled_at, created_at, finished_at) FROM stdin;
\.

COPY public.job_openings (id, tenant_id, title, department_id, designation_id, description, status, created_at, updated_at) FROM stdin;
\.

COPY public.jobs (id, queue, payload, attempts, reserved_at, available_at, created_at) FROM stdin;
\.

COPY public.journal_entries (id, entry_number, entry_date, description, narration, status, total_debit, total_credit, created_by, posted_by, posted_at, reference_type, reference_id, created_at, updated_at, fiscal_period_id, entry_type, approved_by, approved_at, tenant_id, branch_id) FROM stdin;
\.

COPY public.journal_entry_lines (id, journal_entry_id, account_id, description, debit_amount, credit_amount, notes, line_order, created_at, updated_at, tenant_id, cost_center_id, supplier_id, tax_rate, tax_amount, is_tax_line, analysis_id, branch_id, client_id) FROM stdin;
\.

COPY public.kpi_measurements (id, kpi_id, kpi_period_id, measured_value, measured_at, calculation_method, notes, created_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.kpi_periods (id, kpi_id, name, period_type, start_date, end_date, target_value, "order", created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.kpi_tasks (id, kpi_id, task_id, task_name, is_completed, completed_at, notes, created_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.kpis (id, name, description, department_id, calculation_type, calculation_rule, target_value, unit, is_active, created_by, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.landing_about_settings (id, is_visible, eyebrow, title, subtitle, body, cta_label, cta_href, visual_brand_label, highlights, why_eyebrow, why_title, why_subtitle, created_at, updated_at, why_is_visible, visual_tagline, hero_title, hero_subtitle, hero_cta_primary_label, hero_cta_primary_href, hero_cta_secondary_label, hero_cta_secondary_href, services_eyebrow, services_title, services_subtitle, services_cta_label, process_eyebrow, process_title, process_subtitle, cta_title, cta_subtitle, cta_button_label, cta_button_href, contact_eyebrow, contact_title, contact_subtitle, contact_form_intro, sticky_cta_text, articles_eyebrow) FROM stdin;
\.

COPY public.landing_contacts (id, name, email, phone, message, created_at, updated_at) FROM stdin;
\.

COPY public.landing_feature_items (id, icon, title, description, sort_order, is_active, created_at, updated_at) FROM stdin;
\.

COPY public.landing_footer_settings (id, map_enabled, map_height_px, map_embed_url, map_external_url, footer_tagline, footer_intro, heading_about, heading_services, heading_quick_links, heading_contact, show_vendor_credit, created_at, updated_at) FROM stdin;
\.

COPY public.landing_process_steps (id, icon, title, description, sort_order, is_active, created_at, updated_at) FROM stdin;
\.

COPY public.landing_stat_section_settings (id, is_visible, eyebrow, heading, subheading, trust_bar_items, created_at, updated_at) FROM stdin;
\.

COPY public.landing_stats (id, icon, value_prefix, value_number, value_suffix, value_static, title, description, sort_order, is_active, created_at, updated_at) FROM stdin;
\.

COPY public.landing_trust_settings (id, heading, created_at, updated_at) FROM stdin;
\.

COPY public.landing_trusted_partners (id, name, icon, sort_order, is_active, created_at, updated_at, logo_path, show_name) FROM stdin;
\.

COPY public.lead_pipelines (id, tenant_id, name, is_default, created_at, updated_at) FROM stdin;
1	1	مبيعات	t	2027-01-01 05:54:08	2027-01-01 05:54:08
\.

COPY public.lead_statuses (id, tenant_id, key, name, color, sort_order, is_default, is_active, created_at, updated_at, pipeline_id, probability, expected_days, name_en) FROM stdin;
1	1	follow_up	متابعة	info	2	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	1	10	2	\N
4	1	no_answer	لم يرد	warning	3	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	1	0	3	\N
2	1	done	صفقة مكتملة	success	4	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	1	100	0	\N
3	1	lost	خسارة	error	5	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	1	0	0	\N
15	1	new	عميل جديد	primary	1	t	t	2027-01-01 05:54:09	2027-01-01 05:54:09	1	0	0	\N
\.

COPY public.lead_sub_statuses (id, tenant_id, lead_status_id, name, created_at, updated_at) FROM stdin;
\.

COPY public.leave_balances (id, user_id, leave_type_id, year, total_allocated, used, remaining, carried_forward, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.leave_types (id, name, name_ar, description, max_days_per_year, is_paid, requires_approval, is_carry_forward, color, is_active, created_at, updated_at, tenant_id, requires_attachment) FROM stdin;
1	Annual Leave	إجازة سنوية	إجازة سنوية مدفوعة	21	t	t	t	#7367F0	t	2027-01-01 05:54:14	2027-01-01 05:54:14	1	f
2	Sick Leave	إجازة مرضية	إجازة مرضية	30	t	t	f	#EA5455	t	2027-01-01 05:54:14	2027-01-01 05:54:14	1	t
3	Emergency Leave	إجازة طارئة	إجازة طارئة	5	f	t	f	#FF9F43	t	2027-01-01 05:54:14	2027-01-01 05:54:14	1	f
4	Maternity Leave	إجازة أمومة	إجازة أمومة	90	t	t	f	#00CFE8	t	2027-01-01 05:54:14	2027-01-01 05:54:14	1	f
\.

COPY public.leaves (id, user_id, leave_type_id, start_date, end_date, total_days, reason, attachment, status, approved_by, approved_at, rejection_reason, admin_notes, is_paid, created_at, updated_at, deleted_at, cancelled_at, tenant_id, manager_approved_by, manager_approved_at, replaces_leave_id) FROM stdin;
\.

COPY public.liabilities (id, tenant_id, type, party, description, amount, account_id, offset_account_id, issue_date, due_date, project_id, notes, created_by, created_at, updated_at, cost_center_id, deleted_at) FROM stdin;
\.

COPY public.liability_payments (id, tenant_id, liability_id, amount, payment_date, payment_method, bank_account_id, created_by, created_at, updated_at) FROM stdin;
\.

COPY public.medical_insurance_plans (id, tenant_id, name, monthly_cost, employee_share, created_at, updated_at) FROM stdin;
\.

COPY public.migrations (id, migration, batch) FROM stdin;
1	0001_01_01_000000_create_users_table	1
2	0001_01_01_000001_create_cache_table	1
3	0001_01_01_000002_create_jobs_table	1
4	2024_01_22_000001_create_short_leave_requests_table	1
5	2024_01_22_000002_create_salary_advance_requests_table	1
6	2024_01_22_000003_create_request_approvals_table	1
7	2025_01_15_000001_create_currencies_table	1
8	2025_01_15_000006_create_inventory_items_table	1
9	2025_01_15_000007_create_inventory_transactions_table	1
10	2025_12_05_032426_create_qr_codes_table	1
11	2025_12_05_051950_create_calendar_events_table	1
12	2025_12_05_061620_create_expenses_table	1
13	2025_12_05_061622_create_bank_accounts_table	1
14	2025_12_06_023656_add_quantity_to_inventory_items_table	1
15	2025_12_06_023657_create_assets_table	1
16	2025_12_22_230645_create_chart_of_accounts_table	1
17	2025_12_22_230651_create_journal_entries_table	1
18	2025_12_22_230657_create_journal_entry_lines_table	1
19	2025_12_22_235525_create_petty_cashes_table	1
20	2026_01_03_192000_fix_inventory_items_image_column	1
21	2026_01_14_013429_change_inventory_items_image_column_to_string	1
22	2026_01_17_040620_create_personal_access_tokens_table	1
23	2026_01_18_001059_add_two_factor_columns_to_users_table	1
24	2026_01_18_085225_create_roles_table	1
25	2026_01_18_085228_create_permissions_table	1
26	2026_01_18_085231_create_role_permission_table	1
27	2026_01_18_085233_create_user_role_table	1
28	2026_01_18_101142_create_clients_table	1
29	2026_01_18_101143_create_client_documents_table	1
30	2026_01_18_101200_create_tickets_table	1
31	2026_01_18_101201_create_invoices_table	1
32	2026_01_18_101202_create_payments_table	1
33	2026_01_18_101203_create_credit_notes_table	1
34	2026_01_18_102813_create_projects_table	1
35	2026_01_18_102814_create_tasks_table	1
36	2026_01_18_102815_create_tags_table	1
37	2026_01_18_102817_create_project_user_table	1
38	2026_01_18_102818_create_task_subtasks_table	1
39	2026_01_18_102819_create_task_attachments_table	1
40	2026_01_18_102819_create_task_comments_table	1
41	2026_01_18_102820_create_task_dependencies_table	1
42	2026_01_18_102820_create_task_tag_table	1
43	2026_01_18_102821_create_task_activities_table	1
44	2026_01_18_102822_create_contracts_table	1
45	2026_01_18_102822_create_roadmaps_table	1
46	2026_01_18_102822_create_timesheets_table	1
47	2026_01_18_102823_create_roadmap_milestones_table	1
48	2026_01_18_105103_add_hr_fields_to_users_table	1
49	2026_01_18_105103_create_departments_table	1
50	2026_01_18_105104_create_designations_table	1
51	2026_01_18_105104_create_shifts_table	1
52	2026_01_18_105105_create_employee_shifts_table	1
53	2026_01_18_105106_create_leave_types_table	1
54	2026_01_18_105107_create_leaves_table	1
55	2026_01_18_105108_create_leave_balances_table	1
56	2026_01_18_105109_create_attendance_table	1
57	2026_01_18_105110_create_attendance_requests_table	1
58	2026_01_18_105111_create_permission_requests_table	1
59	2026_01_18_105112_create_award_types_table	1
60	2026_01_18_105113_create_appreciations_table	1
61	2026_01_18_105114_create_employee_performance_table	1
62	2026_01_18_105115_create_salaries_table	1
63	2026_01_20_050218_create_fiscal_periods_table	1
64	2026_01_20_050219_create_account_balances_table	1
65	2026_01_20_050221_create_reconciliations_table	1
66	2026_01_20_050222_create_audit_logs_table	1
67	2026_01_20_050244_add_fiscal_period_to_journal_entries_table	1
68	2026_01_20_050246_add_fiscal_period_to_invoices_table	1
69	2026_01_20_050247_add_normal_balance_to_chart_of_accounts_table	1
70	2026_01_20_050248_add_fiscal_period_to_expenses_table	1
71	2026_01_20_050250_add_fiscal_period_to_payments_table	1
72	2026_01_20_050251_add_entry_type_and_approved_by_to_journal_entries_table	1
73	2026_01_20_051458_add_fiscal_period_to_salaries_table	1
74	2026_01_20_062109_add_project_account_department_to_expenses_table	1
75	2026_01_20_073325_add_bank_account_to_payments_and_expenses_table	1
76	2026_01_20_074803_add_contract_and_project_to_invoices_table	1
77	2026_01_20_080000_add_account_id_to_bank_accounts_table	1
78	2026_01_22_015547_add_termination_date_to_users_table	1
79	2026_01_22_015831_add_unique_constraint_to_employee_code	1
80	2026_01_22_114537_add_depreciation_rate_to_inventory_items_table	1
81	2026_01_24_121334_create_roadmap_phases_table	1
82	2026_01_24_121340_create_roadmap_tasks_table	1
83	2026_01_24_121342_create_roadmap_task_assignees_table	1
84	2026_01_24_121343_add_type_to_roadmaps_table	1
85	2026_01_24_124033_update_assets_table_add_status_and_location	1
86	2026_01_24_125351_create_kpis_table	1
87	2026_01_24_125353_create_kpi_periods_table	1
88	2026_01_24_125354_create_kpi_measurements_table	1
89	2026_01_24_125355_create_kpi_tasks_table	1
90	2026_01_24_130936_add_breakdown_to_salaries_table	1
91	2026_01_24_133533_create_vehicles_table	1
92	2026_01_24_133534_create_trips_table	1
93	2026_01_24_133535_create_trip_sections_table	1
94	2026_01_24_133537_create_trip_section_fields_table	1
95	2026_01_24_150000_create_branches_table	1
96	2026_01_24_150100_create_custodies_table	1
97	2026_01_24_150200_create_custody_expenses_table	1
98	2026_01_24_150300_create_custody_documents_table	1
99	2026_01_24_150400_add_branch_id_to_users_table	1
100	2026_01_27_100000_add_view_count_and_is_completed_to_task_attachments_table	1
101	2026_01_27_100001_create_contract_attachments_table	1
102	2026_01_27_120000_add_title_and_location_link_to_contracts_table	1
103	2026_01_27_140000_add_progress_and_delay_to_timesheets_table	1
104	2026_01_27_160000_create_invoice_attachments_table	1
105	2026_01_27_180000_add_type_to_custody_expenses_table	1
106	2026_01_27_180001_add_invoice_id_to_custodies_table	1
107	2026_01_27_180002_add_consumed_budget_to_projects_table	1
108	2026_01_28_100000_create_client_files_table	1
109	2026_01_28_100001_create_settlement_entries_table	1
110	2026_01_28_120000_create_client_activities_table	1
111	2026_02_05_100000_create_project_attachments_table	1
112	2026_02_05_110000_create_task_subtask_attachments_table	1
113	2026_02_09_085447_add_cancelled_at_to_leaves_table	1
114	2026_02_12_120000_create_custody_project_table	1
115	2026_02_12_120001_add_company_fields_to_custodies_table	1
116	2026_02_12_120002_add_billable_to_custody_expenses_table	1
117	2026_02_12_120055_remove_task_permissions_from_client_role	1
118	2026_03_10_120000_add_performance_indexes_for_audit	1
119	2026_03_10_140000_add_rbac_and_list_performance_indexes	1
120	2026_03_12_210141_create_notifications_table	1
121	2026_03_12_220000_ensure_notifications_table	1
122	2026_03_14_120000_add_chat_fields_to_task_comments	1
123	2026_03_14_120001_create_task_comment_attachments_table	1
124	2026_03_14_150000_create_attendance_logs_table	1
125	2026_03_14_150001_add_lat_lng_to_attendances_table	1
126	2026_03_14_150002_backfill_attendance_logs_from_attendances	1
127	2026_03_15_100000_create_user_permission_overrides_table	1
128	2026_03_16_100000_add_given_at_renewed_at_to_custodies_table	1
129	2026_03_16_100000_create_estimates_table	1
130	2026_03_16_100001_add_expense_category_to_custody_expenses_table	1
131	2026_03_16_110000_create_proposals_table	1
132	2026_03_16_120000_add_party_and_upload_only_to_contracts	1
133	2026_03_16_120000_create_custody_renewals_table	1
134	2026_03_16_120000_create_government_invoices_table	1
135	2026_03_16_120001_add_project_id_to_custody_expenses_table	1
136	2026_03_16_120002_add_assigned_approver_id_to_custodies_table	1
137	2026_03_16_140000_create_payroll_schema_table	1
138	2026_03_16_180000_add_performance_indexes_reports_ledger	1
139	2026_03_17_100000_add_performance_indexes_clients_notifications	1
140	2026_03_17_120000_add_contracts_client_id_index	1
141	2026_03_18_100000_create_ai_brain_alerts_table	1
142	2026_03_18_100000_create_autonomous_system_tables	1
143	2026_03_18_100000_create_erp_brain_tables	1
144	2026_03_18_100001_add_enterprise_performance_indexes	1
145	2026_03_18_120000_create_observability_tables	1
146	2026_03_19_100000_add_load_performance_indexes	1
147	2026_03_19_100000_create_landing_contacts_table	1
148	2026_03_19_120000_add_timesheets_and_list_performance_indexes	1
149	2026_03_20_100000_create_tenants_table	1
150	2026_03_20_100001_add_tenant_id_to_all_tables	1
151	2026_03_20_100002_seed_default_tenant_and_assign_tenant_id	1
152	2026_03_20_120000_create_project_chat_tables	1
153	2026_03_20_140000_add_notify_project_chat_to_users_table	1
154	2026_03_20_160000_add_notification_preferences_to_users_table	1
155	2026_03_20_200000_add_created_at_index_to_audit_logs_table	1
156	2026_03_21_100000_create_site_contact_infos_table	1
157	2026_03_21_100000_create_user_security_events_table	1
158	2026_03_21_100001_create_site_services_table	1
159	2026_03_21_120000_add_journal_entries_status_entry_date_index	1
160	2026_03_21_120000_make_landing_contacts_email_nullable	1
161	2026_03_21_140000_create_landing_trust_tables	1
162	2026_03_21_160000_add_follow_up_at_to_clients_table	1
163	2026_03_21_160000_rename_hr_kpis_permission_slugs_to_kpis_module	1
164	2026_03_21_180000_add_renewal_and_calendar_link_to_client_documents	1
165	2026_03_21_200000_add_sort_order_to_clients_table	1
166	2026_03_21_200000_create_price_quotes_table	1
167	2026_03_22_100000_create_warehouses_table	1
168	2026_03_22_100001_add_warehouse_id_to_inventory_items_table	1
169	2026_03_22_100002_create_stock_movements_table	1
170	2026_03_22_100003_create_damage_records_table	1
171	2026_03_22_140000_add_notifications_notifiable_created_index	1
172	2026_03_22_160000_custodies_employee_only_drop_client_project_links	1
173	2026_03_23_100000_add_dashboard_and_invoice_performance_indexes	1
174	2026_03_23_160000_add_logo_path_to_landing_trusted_partners_table	1
175	2026_03_23_170000_backfill_null_tenant_id_on_custodies_table	1
176	2026_03_23_180000_create_user_sessions_table	1
177	2026_03_23_200000_add_branches_listing_index	1
178	2026_03_23_200000_add_tenant_created_at_list_indexes	1
179	2026_03_23_210000_add_projects_tasks_branches_tenant_created_at_indexes	1
180	2026_03_23_220000_add_status_created_at_listing_indexes	1
181	2026_03_23_220000_add_users_tenant_created_at_list_index	1
182	2026_03_23_230000_add_invoices_expenses_tenant_created_at_indexes	1
183	2026_03_23_240000_add_payments_estimates_tenant_created_at_indexes	1
184	2026_03_23_250000_add_credit_notes_proposals_tenant_created_at_indexes	1
185	2026_03_24_030000_add_custodies_tenant_created_at_index	1
186	2026_03_24_120000_add_stock_movements_journal_entries_tenant_created_at_indexes	1
187	2026_03_24_140000_add_custody_expenses_documents_tenant_created_at_indexes	1
188	2026_03_24_154336_create_push_subscriptions_table	1
189	2026_03_24_160000_payroll_schema_templates_and_user_payroll_link	1
190	2026_03_24_200000_add_portal_password_recoverable_to_users_table	1
191	2026_03_24_200000_add_project_renewal_fields_to_projects_table	1
192	2026_03_24_210000_add_show_name_to_landing_trusted_partners_table	1
193	2026_03_24_220000_add_jobs_and_sessions_performance_indexes	1
194	2026_03_24_220000_add_late_flexibility_to_payroll_schema_table	1
195	2026_03_24_230000_add_settlement_fields_to_clients_table	1
196	2026_03_25_070000_add_must_change_password_to_users_table	1
197	2026_03_25_090000_create_forgot_password_requests_table	1
198	2026_03_27_120000_add_users_role_status_index_for_roster_queries	1
199	2026_03_28_120000_add_users_department_id_status_index	1
200	2026_03_28_120000_create_user_invites_table	1
201	2026_03_28_130000_add_disk_to_project_attachments_table	1
202	2026_04_09_160000_custodies_unique_code_per_tenant	1
203	2026_04_11_120000_add_projects_project_manager_created_at_index	1
204	2026_04_11_120000_create_dashboard_daily_rollups_table	1
205	2026_04_11_180000_add_idempotency_key_to_payments_table	1
206	2026_04_11_200000_create_dashboard_work_counter_tables	1
207	2026_04_12_100000_add_notifications_notifiable_read_at_index	1
208	2026_04_12_100000_create_dashboard_daily_metrics_table	1
209	2026_04_12_110000_add_personal_access_tokens_tokenable_id_index	1
210	2026_04_12_120000_add_seo_fields_to_site_services_table	1
211	2026_04_12_120000_add_tasks_project_id_created_at_index	1
212	2026_04_12_130000_add_client_activities_client_id_created_at_index	1
213	2026_04_12_140000_add_tickets_tenant_id_created_at_index	1
214	2026_04_12_141000_create_auth_audit_logs_table	1
215	2026_04_12_150000_add_ticket_messages_ticket_id_created_at_index	1
216	2026_04_12_150000_create_dashboard_event_feed_and_summary_cache_tables	1
217	2026_04_12_160000_add_calendar_events_tenant_id_start_date_index	1
218	2026_04_12_161000_adaptive_security_tables	1
219	2026_04_12_170000_create_dashboard_snapshots_table	1
220	2026_04_12_200000_add_branch_id_to_clients_table	1
221	2026_04_12_200000_create_resource_articles_table	1
222	2026_04_12_210000_create_api_refresh_tokens_table	1
223	2026_04_28_100000_add_client_file_id_to_custodies_table	1
224	2026_04_28_100001_add_honorarium_fields_to_client_files_table	1
225	2026_04_28_100002_create_client_file_invoices_table	1
226	2026_04_28_110000_add_cta_fields_to_resource_articles_table	1
227	2026_04_28_110001_create_blog_section_settings_table	1
228	2026_04_28_110002_create_article_leads_table	1
229	2026_04_28_120000_add_price_category_to_resource_articles_table	1
230	2026_04_28_200000_add_renewal_fields_to_client_files_table	1
231	2026_04_28_210000_link_government_invoices_to_custodies	1
232	2026_04_28_220000_add_payments_to_client_file_invoices	1
233	2026_04_29_000001_sync_roadmap_permissions	1
234	2026_04_29_100000_add_client_id_to_custodies_table	1
235	2026_04_29_120000_create_landing_stats_tables	1
236	2026_04_29_140000_create_landing_footer_settings_table	1
237	2026_06_10_200000_add_accuracy_to_attendance_logs_table	1
238	2026_06_11_000001_add_user_name_snapshot_to_audit_logs	1
239	2026_06_11_100000_create_employee_documents_table	1
240	2026_06_16_100000_resequence_client_sort_order_per_branch	1
241	2026_06_16_120000_branch_scoped_client_file_and_project_numbers	1
242	2026_06_16_130000_add_government_entity_and_city_to_projects_table	1
243	2026_06_17_100000_restore_global_client_sort_order	1
244	2026_07_22_120000_add_branch_fields_to_site_contact_infos_table	1
245	2026_07_22_120000_create_platform_brands_table	1
246	2026_07_22_130000_create_system_settings_table	1
247	2026_07_22_140000_create_landing_about_tables	1
248	2026_07_22_150000_expand_landing_about_page_copy	1
249	2026_07_30_120000_add_location_source_to_contracts_table	1
250	2026_07_30_130000_widen_contract_text_columns	1
251	2026_08_04_120000_backfill_null_branch_ids_on_files_and_projects	1
252	2026_12_07_100000_create_lead_statuses_table	1
253	2026_12_07_110000_add_lead_stage_columns_to_clients_table	1
254	2026_12_07_120000_add_project_names_to_clients_table	1
255	2026_12_07_130000_drop_settlement_columns_from_clients_table	1
256	2026_12_07_140000_create_module_settings_table	1
257	2026_12_07_150000_add_loss_reason_to_clients_table	1
258	2026_12_07_160000_create_crm_options_table	1
259	2026_12_07_170000_create_client_journey_stages_table	1
260	2026_12_07_180000_add_lead_pipelines_and_sub_statuses	1
261	2026_12_07_190000_add_missing_crm_option_defaults	1
262	2026_12_07_200000_create_crm_teams_and_auto_assignment_tables	1
263	2026_12_07_210000_add_name_en_to_lead_statuses_table	1
264	2026_12_07_220000_make_clients_email_nullable	1
265	2026_12_07_230000_add_price_quote_id_to_contracts_table	1
266	2026_12_07_240000_create_contract_payment_schedules_table	1
267	2026_12_07_250000_create_deals_table	1
268	2026_12_07_260000_add_contact_fields_to_clients_table	1
269	2026_12_07_270000_add_moderator_role	1
270	2026_12_08_100000_keep_only_four_lead_stages	1
271	2026_12_08_110000_fix_closing_default_lead_stage	1
272	2026_12_08_120000_backfill_users_tenant_id	1
273	2026_12_08_130000_add_unit_fields_to_clients_table	1
274	2026_12_08_140000_add_sales_role	1
275	2026_12_09_100000_add_workflow_roles	1
276	2026_12_09_110000_create_client_workflow_tables	1
277	2026_12_09_120000_grant_granular_technical_office_permissions	1
278	2026_12_09_200000_seed_unit_crm_options	1
279	2026_12_10_100000_add_stock_reservation_columns	1
280	2026_12_10_110000_create_suppliers_table	1
281	2026_12_10_120000_add_warehouse_type_and_movement_number	1
282	2026_12_12_100000_add_inventory_supply_report_permissions	1
283	2026_12_13_100000_grant_items_view_to_warehouse_viewers	1
284	2026_12_13_110000_add_warehouse_to_client_materials	1
285	2026_12_13_120000_add_ordered_qty_to_client_materials	1
286	2026_12_14_100000_add_role_id_to_designations	1
287	2026_12_14_110000_attach_missing_user_roles	1
288	2026_12_14_120000_move_activity_notes_to_client_notes	1
289	2026_12_14_130000_add_delivered_qty_to_client_materials	1
290	2026_12_15_100000_add_asset_flag_cost_center_and_custody_log	1
291	2026_12_16_100000_create_client_material_returns_table	1
292	2026_12_16_110000_add_review_columns_to_client_documents	1
293	2026_12_16_120000_create_client_helpers_table	1
294	2026_12_16_130000_add_owner_secretary_role	1
295	2026_12_16_140000_add_designer_3d_role	1
296	2026_12_17_100000_add_designer_2d_role	1
297	2026_12_17_100000_add_visit_location_to_clients_table	1
298	2026_12_17_110000_rename_materials_and_offer_stage_labels	1
299	2026_12_17_120000_add_client_history_permission	1
300	2026_12_17_130000_add_potential_clients_permission	1
301	2026_12_17_140000_add_new_client_lead_stage	1
302	2026_12_17_140000_create_workflow_stages_table	1
303	2026_12_19_100000_add_sales_clients_page_permission	1
304	2026_12_19_100000_add_stage_merge_and_permissions	1
305	2026_12_20_100000_add_workflow_helpers_permission	1
306	2026_12_20_100000_create_client_boqs_tables	1
307	2026_12_20_110000_add_icon_to_workflow_stages	1
308	2026_12_20_110000_create_cost_centers	1
309	2026_12_20_130000_split_leads_permission	1
310	2026_12_20_140000_add_offer_to_price_quotes	1
311	2026_12_20_150000_role_restrictions_to_permissions	1
312	2026_12_21_100000_add_client_stage_permissions	1
313	2026_12_21_100000_add_custody_collection_and_payment_methods	1
314	2026_12_21_110000_add_boq_columns_and_offer_sections	1
315	2026_12_21_110000_add_default_cost_center_to_users	1
316	2026_12_22_100000_add_project_link_to_contracts_table	1
317	2026_12_22_100000_add_supplier_payables_and_inventory_accounts	1
318	2026_12_22_110000_create_project_boqs_table	1
319	2026_12_22_120000_add_project_id_to_stock_movements_table	1
320	2026_12_23_100000_add_transaction_id_to_payments_table	1
321	2026_12_23_110000_recompute_chart_account_current_balance	1
322	2026_12_23_120000_add_instapay_and_cost_center_to_client_money	1
323	2026_12_23_130000_create_vouchers	1
324	2026_12_23_150000_add_boq_document_to_contracts_table	1
325	2026_12_23_200000_create_budgets	1
326	2026_12_23_210000_add_posting_attributes_to_chart_of_accounts	1
327	2026_12_23_220000_add_approval_to_custody_expenses	1
328	2026_12_23_230000_create_bank_statement_lines	1
329	2026_12_23_240000_add_tax_to_journal_entry_lines	1
330	2026_12_24_100000_add_fixed_assets_stock_counts_and_project_trace	1
331	2026_12_24_100000_add_portal_client_id_to_users_table	1
332	2026_12_24_200000_ensure_supplier_payable_account	1
333	2026_12_25_100000_create_account_analyses	1
334	2026_12_25_110000_add_analysis_to_expenses_and_custody_expenses	1
335	2026_12_25_120000_add_place_to_assets	1
336	2026_12_25_130000_create_voucher_attachments	1
337	2026_12_25_140000_add_post_closed_period_permission	1
338	2026_12_25_150000_add_bank_account_to_paid_documents	1
339	2026_12_26_100000_add_custom_fields_to_clients_table	1
340	2026_12_26_120000_add_approval_to_budgets	1
341	2026_12_26_120000_add_custom_fields_to_projects_table	1
342	2026_12_26_130000_add_supplier_to_expenses	1
343	2026_12_26_140000_allow_partially_paid_client_file_invoices	1
344	2026_12_26_150000_add_custom_activity_and_cost_center_lists	1
345	2026_12_26_230000_add_activity_type_other_to_chart_of_accounts	1
346	2026_12_27_100000_sync_linked_bank_balances_from_ledger	1
347	2026_12_27_110000_create_contracting_and_treasury_tables	1
348	2026_12_27_120000_add_branches_to_finance	1
349	2026_12_27_130000_add_project_id_to_warehouses	1
350	2026_12_27_140000_add_edit_approved_study_permission	1
351	2026_12_27_140000_add_project_id_to_damage_records	1
352	2026_12_28_120000_add_asset_group_to_inventory_items	1
353	2026_12_28_120000_add_stage_states_to_projects_table	1
354	2026_12_28_130000_add_site_fields_to_projects_table	1
355	2026_12_28_130000_split_boq_pricing_stage	1
356	2026_12_28_140000_add_project_id_to_trips_and_petty_cashes	1
357	2026_12_28_150000_create_project_design_stages_table	1
358	2026_12_29_100000_add_stage_departments	1
359	2026_12_29_100000_revoke_staff_salary_permissions	1
360	2026_12_29_120000_add_tax_invoice_fields_to_invoices	1
361	2026_12_29_130000_create_recruitment	1
362	2026_12_29_140000_add_two_stage_approval	1
363	2026_12_29_150000_add_config_to_workflow_stages	1
364	2026_12_29_160000_create_overtime_requests	1
365	2026_12_29_170000_add_stage_overrides_to_clients	1
366	2026_12_29_180000_add_timesheets_approve_permission	1
367	2026_12_29_190000_create_work_sites	1
368	2026_12_29_200000_add_cost_center_id_to_stock_movements	1
369	2026_12_29_210000_make_timesheet_start_time_nullable	1
370	2026_12_29_220000_link_attendance_to_project_hours	1
371	2026_12_29_230000_add_project_cost_basis_to_users	1
372	2026_12_29_240000_add_pay_type_to_users	1
373	2026_12_29_250000_add_client_id_to_workflow_stages	1
374	2026_12_29_260000_create_training	1
375	2026_12_29_270000_create_penalties	1
376	2026_12_30_090000_add_soft_deletes_to_finance_documents	1
377	2026_12_30_100000_add_annex_finance_fields	1
378	2026_12_30_100000_add_shop_drawing_stage	1
379	2026_12_30_110000_add_branch_and_soft_deletes_to_chart_of_accounts	1
380	2026_12_30_110000_add_end_journey_permission	1
381	2026_12_30_110000_add_requires_attachment_to_leave_types	1
382	2026_12_30_120000_add_custody_and_general_expense_accounts	1
383	2026_12_30_120000_add_soft_deletes_to_budgets_and_cost_centers	1
384	2026_12_30_180000_grant_hr_reports_to_hr_roles	1
385	2026_12_30_200000_add_installment_postponement	1
386	2026_12_30_200000_add_profile_fields_to_users_and_job_applicants	1
387	2026_12_30_200000_create_user_work_site_table	1
388	2026_12_30_200001_add_locations_to_attendances_table	1
389	2026_12_30_300000_add_hr_insurance	1
390	2026_12_30_400000_backfill_employee_codes	1
391	2026_12_30_400000_normalize_journal_entry_dates	1
392	2026_12_31_100000_add_advance_start_month_and_postpone_requests	1
393	2026_12_31_100000_allow_on_leave_and_terminated_user_status	1
394	2026_12_31_110000_create_daily_work_sites_table	1
395	2026_12_31_200000_add_exchange_rate_to_finance_documents	1
396	2026_12_31_210000_backfill_stock_movement_cost_centers	1
397	2027_01_01_100000_guard_posted_entries_and_index_child_rows	1
398	2027_01_02_100000_add_project_id_to_client_materials	1
\.

COPY public.module_settings (id, key, value, created_at, updated_at) FROM stdin;
\.

COPY public.notifications (id, type, notifiable_type, notifiable_id, data, read_at, created_at, updated_at) FROM stdin;
\.

COPY public.observability_error_logs (id, error_type, severity, message, stack_trace, user_id, route, method, request_data, ip_address, user_agent, resolved, resolved_at, resolved_by, created_at, updated_at) FROM stdin;
\.

COPY public.observability_metrics_snapshots (id, metric_key, value, unit, tags, measured_at, created_at, updated_at) FROM stdin;
\.

COPY public.observability_system_alerts (id, type, severity, title, message, context, acknowledged, acknowledged_at, acknowledged_by, created_at, updated_at) FROM stdin;
\.

COPY public.overtime_requests (id, tenant_id, user_id, month, year, minutes, hour_rate, amount, status, manager_approved_by, manager_approved_at, approved_by, approved_at, rejection_reason, created_at, updated_at) FROM stdin;
\.

COPY public.password_reset_tokens (email, token, created_at) FROM stdin;
\.

COPY public.payments (id, payment_number, invoice_id, client_id, client_name, invoice_number, amount, currency, payment_method, status, payment_date, reference_number, description, notes, created_by, processed_at, created_at, updated_at, deleted_at, fiscal_period_id, bank_account_id, tenant_id, idempotency_key, custody_id, transaction_id, cost_center_id, is_advance, counter_account_id, exchange_rate) FROM stdin;
\.

COPY public.payroll_schema (id, late_deduction_type, late_deduction_value, transport_allowance_default, misconduct_deduction_default, leave_deduction_daily_ratio, created_at, updated_at, tenant_id, name, name_ar, is_default, bonus_default, incentive_items, late_grace_minutes, late_strict_mode) FROM stdin;
1	per_occurrence	10.00	0.00	0.00	0.0333	2027-01-01 05:54:07	2027-01-01 05:54:07	1	Default	قالب افتراضي	t	0.00	\N	0	f
\.

COPY public.penalties (id, tenant_id, user_id, penalty_type_id, penalty_date, reason, salary_adjustment_request_id, created_by, created_at, updated_at, deleted_at) FROM stdin;
\.

COPY public.penalty_types (id, tenant_id, name, default_deduction, is_active, created_at, updated_at) FROM stdin;
1	1	إنذار شفهي	\N	t	2027-01-01 05:54:12	2027-01-01 05:54:12
2	1	إنذار كتابي	\N	t	2027-01-01 05:54:12	2027-01-01 05:54:12
3	1	خصم من الراتب	\N	t	2027-01-01 05:54:12	2027-01-01 05:54:12
4	1	وقف عن العمل	\N	t	2027-01-01 05:54:12	2027-01-01 05:54:12
\.

COPY public.permission_requests (id, user_id, type, title, description, start_date, end_date, start_time, end_time, status, approved_by, approved_at, rejection_reason, admin_notes, attachment, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.permissions (id, name, name_ar, slug, module, description, description_ar, is_active, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
1	View potential clients	عرض العملاء المحتملين	leads.view	leads	Permission to view in leads module	صلاحية عرض العملاء المحتملين في وحدة leads	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
2	Create Clients	إنشاء عملاء	clients.create	clients	Permission to create in clients module	صلاحية إنشاء عملاء في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
3	View Clients	عرض العملاء	clients.view	clients	Permission to view in clients module	صلاحية عرض العملاء في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
4	Edit Clients	تعديل العملاء	clients.edit	clients	Permission to edit in clients module	صلاحية تعديل العملاء في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
5	Delete Clients	حذف العملاء	clients.delete	clients	Permission to delete in clients module	صلاحية حذف العملاء في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
6	Export Clients	تصدير العملاء	clients.export	clients	Permission to export in clients module	صلاحية تصدير العملاء في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
7	Reveal/copy client portal password	كشف ونسخ كلمة مرور بوابة العميل	clients.copy_portal_credentials	clients	Permission to copy_portal_credentials in clients module	صلاحية كشف ونسخ كلمة مرور بوابة العميل في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
8	View client action history	عرض سجل إجراءات العميل	clients.history.view	clients	Permission to history.view in clients module	صلاحية عرض سجل إجراءات العميل في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
9	Restrict to own clients only	قيد: عملاؤه المسندون إليه فقط	clients.own_only	clients	Permission to own_only in clients module	صلاحية قيد: عملاؤه المسندون إليه فقط في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
10	Restriction: cannot open client profile page	قيد: لا يفتح صفحة العميل	clients.profile.hidden	clients	Permission to profile.hidden in clients module	صلاحية قيد: لا يفتح صفحة العميل في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
11	View client BOQ (prices included)	عرض مقايسة العميل (بالأسعار)	clients.boq.view	clients	Permission to boq.view in clients module	صلاحية عرض مقايسة العميل (بالأسعار) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
12	Edit client BOQ	تعديل مقايسة العميل	clients.boq.edit	clients	Permission to boq.edit in clients module	صلاحية تعديل مقايسة العميل في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
13	View client account guide (internal)	عرض دليل الحسابات (داخلي)	clients.boq.guide	clients	Permission to boq.guide in clients module	صلاحية عرض دليل الحسابات (داخلي) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
14	Add BOQ column	إضافة عمود في المقايسة	clients.boq.columns.add	clients	Permission to boq.columns.add in clients module	صلاحية إضافة عمود في المقايسة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
15	Edit BOQ columns (label, visibility, order)	تعديل أعمدة المقايسة	clients.boq.columns.edit	clients	Permission to boq.columns.edit in clients module	صلاحية تعديل أعمدة المقايسة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
16	Delete BOQ column	حذف عمود من المقايسة	clients.boq.columns.delete	clients	Permission to boq.columns.delete in clients module	صلاحية حذف عمود من المقايسة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
17	Add account guide column	إضافة عمود في دليل الحسابات	clients.boq.guide.columns.add	clients	Permission to boq.guide.columns.add in clients module	صلاحية إضافة عمود في دليل الحسابات في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
18	Edit account guide columns	تعديل أعمدة دليل الحسابات	clients.boq.guide.columns.edit	clients	Permission to boq.guide.columns.edit in clients module	صلاحية تعديل أعمدة دليل الحسابات في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
19	Delete account guide column	حذف عمود من دليل الحسابات	clients.boq.guide.columns.delete	clients	Permission to boq.guide.columns.delete in clients module	صلاحية حذف عمود من دليل الحسابات في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
20	View stage: Data	عرض مرحلة بيانات وبياناتها	clients.stage.data.view	clients	Permission to stage.data.view in clients module	صلاحية عرض مرحلة بيانات وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
21	Act on stage: Data (record, upload, complete)	تنفيذ إجراءات مرحلة بيانات (تسجيل، رفع ملفات، إنهاء)	clients.stage.data.act	clients	Permission to stage.data.act in clients module	صلاحية تنفيذ إجراءات مرحلة بيانات (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
22	Add notes on stage: Data	إضافة ملاحظات على مرحلة بيانات	clients.stage.data.note	clients	Permission to stage.data.note in clients module	صلاحية إضافة ملاحظات على مرحلة بيانات في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
23	Reassign stage: Data	تغيير مسؤول مرحلة بيانات	clients.stage.data.reassign	clients	Permission to stage.data.reassign in clients module	صلاحية تغيير مسؤول مرحلة بيانات في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
24	Send client back to stage: Data	إرجاع العميل إلى مرحلة بيانات	clients.stage.data.rewind	clients	Permission to stage.data.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة بيانات في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
25	View stage: Visit booking	عرض مرحلة اتفاق على معاينة وبياناتها	clients.stage.booking.view	clients	Permission to stage.booking.view in clients module	صلاحية عرض مرحلة اتفاق على معاينة وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
26	Act on stage: Visit booking (record, upload, complete)	تنفيذ إجراءات مرحلة اتفاق على معاينة (تسجيل، رفع ملفات، إنهاء)	clients.stage.booking.act	clients	Permission to stage.booking.act in clients module	صلاحية تنفيذ إجراءات مرحلة اتفاق على معاينة (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
27	Add notes on stage: Visit booking	إضافة ملاحظات على مرحلة اتفاق على معاينة	clients.stage.booking.note	clients	Permission to stage.booking.note in clients module	صلاحية إضافة ملاحظات على مرحلة اتفاق على معاينة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
28	Reassign stage: Visit booking	تغيير مسؤول مرحلة اتفاق على معاينة	clients.stage.booking.reassign	clients	Permission to stage.booking.reassign in clients module	صلاحية تغيير مسؤول مرحلة اتفاق على معاينة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
29	Send client back to stage: Visit booking	إرجاع العميل إلى مرحلة اتفاق على معاينة	clients.stage.booking.rewind	clients	Permission to stage.booking.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة اتفاق على معاينة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
30	View stage: Visit	عرض مرحلة معاينة وبياناتها	clients.stage.visit.view	clients	Permission to stage.visit.view in clients module	صلاحية عرض مرحلة معاينة وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
31	Act on stage: Visit (record, upload, complete)	تنفيذ إجراءات مرحلة معاينة (تسجيل، رفع ملفات، إنهاء)	clients.stage.visit.act	clients	Permission to stage.visit.act in clients module	صلاحية تنفيذ إجراءات مرحلة معاينة (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
32	Add notes on stage: Visit	إضافة ملاحظات على مرحلة معاينة	clients.stage.visit.note	clients	Permission to stage.visit.note in clients module	صلاحية إضافة ملاحظات على مرحلة معاينة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
33	Reassign stage: Visit	تغيير مسؤول مرحلة معاينة	clients.stage.visit.reassign	clients	Permission to stage.visit.reassign in clients module	صلاحية تغيير مسؤول مرحلة معاينة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
34	Send client back to stage: Visit	إرجاع العميل إلى مرحلة معاينة	clients.stage.visit.rewind	clients	Permission to stage.visit.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة معاينة في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
35	View stage: 2D design	عرض مرحلة تصميم 2D وبياناتها	clients.stage.design2d.view	clients	Permission to stage.design2d.view in clients module	صلاحية عرض مرحلة تصميم 2D وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
36	Act on stage: 2D design (record, upload, complete)	تنفيذ إجراءات مرحلة تصميم 2D (تسجيل، رفع ملفات، إنهاء)	clients.stage.design2d.act	clients	Permission to stage.design2d.act in clients module	صلاحية تنفيذ إجراءات مرحلة تصميم 2D (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
37	Add notes on stage: 2D design	إضافة ملاحظات على مرحلة تصميم 2D	clients.stage.design2d.note	clients	Permission to stage.design2d.note in clients module	صلاحية إضافة ملاحظات على مرحلة تصميم 2D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
38	Reassign stage: 2D design	تغيير مسؤول مرحلة تصميم 2D	clients.stage.design2d.reassign	clients	Permission to stage.design2d.reassign in clients module	صلاحية تغيير مسؤول مرحلة تصميم 2D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
39	Send client back to stage: 2D design	إرجاع العميل إلى مرحلة تصميم 2D	clients.stage.design2d.rewind	clients	Permission to stage.design2d.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة تصميم 2D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
40	View stage: Owner meeting	عرض مرحلة اجتماع المالك وبياناتها	clients.stage.meeting.view	clients	Permission to stage.meeting.view in clients module	صلاحية عرض مرحلة اجتماع المالك وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
41	Act on stage: Owner meeting (record, upload, complete)	تنفيذ إجراءات مرحلة اجتماع المالك (تسجيل، رفع ملفات، إنهاء)	clients.stage.meeting.act	clients	Permission to stage.meeting.act in clients module	صلاحية تنفيذ إجراءات مرحلة اجتماع المالك (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
42	Add notes on stage: Owner meeting	إضافة ملاحظات على مرحلة اجتماع المالك	clients.stage.meeting.note	clients	Permission to stage.meeting.note in clients module	صلاحية إضافة ملاحظات على مرحلة اجتماع المالك في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
43	Reassign stage: Owner meeting	تغيير مسؤول مرحلة اجتماع المالك	clients.stage.meeting.reassign	clients	Permission to stage.meeting.reassign in clients module	صلاحية تغيير مسؤول مرحلة اجتماع المالك في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
44	Send client back to stage: Owner meeting	إرجاع العميل إلى مرحلة اجتماع المالك	clients.stage.meeting.rewind	clients	Permission to stage.meeting.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة اجتماع المالك في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
45	View stage: 3D price offer	عرض مرحلة عرض سعر 3D وبياناتها	clients.stage.price3d.view	clients	Permission to stage.price3d.view in clients module	صلاحية عرض مرحلة عرض سعر 3D وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
46	Act on stage: 3D price offer (record, upload, complete)	تنفيذ إجراءات مرحلة عرض سعر 3D (تسجيل، رفع ملفات، إنهاء)	clients.stage.price3d.act	clients	Permission to stage.price3d.act in clients module	صلاحية تنفيذ إجراءات مرحلة عرض سعر 3D (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
47	Add notes on stage: 3D price offer	إضافة ملاحظات على مرحلة عرض سعر 3D	clients.stage.price3d.note	clients	Permission to stage.price3d.note in clients module	صلاحية إضافة ملاحظات على مرحلة عرض سعر 3D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
48	Reassign stage: 3D price offer	تغيير مسؤول مرحلة عرض سعر 3D	clients.stage.price3d.reassign	clients	Permission to stage.price3d.reassign in clients module	صلاحية تغيير مسؤول مرحلة عرض سعر 3D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
49	Send client back to stage: 3D price offer	إرجاع العميل إلى مرحلة عرض سعر 3D	clients.stage.price3d.rewind	clients	Permission to stage.price3d.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة عرض سعر 3D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
50	View stage: 3D design	عرض مرحلة تصميم 3D وبياناتها	clients.stage.design3d.view	clients	Permission to stage.design3d.view in clients module	صلاحية عرض مرحلة تصميم 3D وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
51	Act on stage: 3D design (record, upload, complete)	تنفيذ إجراءات مرحلة تصميم 3D (تسجيل، رفع ملفات، إنهاء)	clients.stage.design3d.act	clients	Permission to stage.design3d.act in clients module	صلاحية تنفيذ إجراءات مرحلة تصميم 3D (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
52	Add notes on stage: 3D design	إضافة ملاحظات على مرحلة تصميم 3D	clients.stage.design3d.note	clients	Permission to stage.design3d.note in clients module	صلاحية إضافة ملاحظات على مرحلة تصميم 3D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
53	Reassign stage: 3D design	تغيير مسؤول مرحلة تصميم 3D	clients.stage.design3d.reassign	clients	Permission to stage.design3d.reassign in clients module	صلاحية تغيير مسؤول مرحلة تصميم 3D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
54	Send client back to stage: 3D design	إرجاع العميل إلى مرحلة تصميم 3D	clients.stage.design3d.rewind	clients	Permission to stage.design3d.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة تصميم 3D في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
55	View stage: Shop drawing	عرض مرحلة شوب دروينج وبياناتها	clients.stage.shop_drawing.view	clients	Permission to stage.shop_drawing.view in clients module	صلاحية عرض مرحلة شوب دروينج وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
56	Act on stage: Shop drawing (record, upload, complete)	تنفيذ إجراءات مرحلة شوب دروينج (تسجيل، رفع ملفات، إنهاء)	clients.stage.shop_drawing.act	clients	Permission to stage.shop_drawing.act in clients module	صلاحية تنفيذ إجراءات مرحلة شوب دروينج (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
57	Add notes on stage: Shop drawing	إضافة ملاحظات على مرحلة شوب دروينج	clients.stage.shop_drawing.note	clients	Permission to stage.shop_drawing.note in clients module	صلاحية إضافة ملاحظات على مرحلة شوب دروينج في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
58	Reassign stage: Shop drawing	تغيير مسؤول مرحلة شوب دروينج	clients.stage.shop_drawing.reassign	clients	Permission to stage.shop_drawing.reassign in clients module	صلاحية تغيير مسؤول مرحلة شوب دروينج في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
59	Send client back to stage: Shop drawing	إرجاع العميل إلى مرحلة شوب دروينج	clients.stage.shop_drawing.rewind	clients	Permission to stage.shop_drawing.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة شوب دروينج في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
60	View stage: Quantity take-off	عرض مرحلة حصر الكمية وبياناتها	clients.stage.materials.view	clients	Permission to stage.materials.view in clients module	صلاحية عرض مرحلة حصر الكمية وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
61	Act on stage: Quantity take-off (record, upload, complete)	تنفيذ إجراءات مرحلة حصر الكمية (تسجيل، رفع ملفات، إنهاء)	clients.stage.materials.act	clients	Permission to stage.materials.act in clients module	صلاحية تنفيذ إجراءات مرحلة حصر الكمية (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
62	Add notes on stage: Quantity take-off	إضافة ملاحظات على مرحلة حصر الكمية	clients.stage.materials.note	clients	Permission to stage.materials.note in clients module	صلاحية إضافة ملاحظات على مرحلة حصر الكمية في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
63	Reassign stage: Quantity take-off	تغيير مسؤول مرحلة حصر الكمية	clients.stage.materials.reassign	clients	Permission to stage.materials.reassign in clients module	صلاحية تغيير مسؤول مرحلة حصر الكمية في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
64	Send client back to stage: Quantity take-off	إرجاع العميل إلى مرحلة حصر الكمية	clients.stage.materials.rewind	clients	Permission to stage.materials.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة حصر الكمية في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
65	View stage: BOQ pricing	عرض مرحلة التسعير وبياناتها	clients.stage.boq_pricing.view	clients	Permission to stage.boq_pricing.view in clients module	صلاحية عرض مرحلة التسعير وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
66	Act on stage: BOQ pricing (record, upload, complete)	تنفيذ إجراءات مرحلة التسعير (تسجيل، رفع ملفات، إنهاء)	clients.stage.boq_pricing.act	clients	Permission to stage.boq_pricing.act in clients module	صلاحية تنفيذ إجراءات مرحلة التسعير (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
67	Add notes on stage: BOQ pricing	إضافة ملاحظات على مرحلة التسعير	clients.stage.boq_pricing.note	clients	Permission to stage.boq_pricing.note in clients module	صلاحية إضافة ملاحظات على مرحلة التسعير في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
68	Reassign stage: BOQ pricing	تغيير مسؤول مرحلة التسعير	clients.stage.boq_pricing.reassign	clients	Permission to stage.boq_pricing.reassign in clients module	صلاحية تغيير مسؤول مرحلة التسعير في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
69	Send client back to stage: BOQ pricing	إرجاع العميل إلى مرحلة التسعير	clients.stage.boq_pricing.rewind	clients	Permission to stage.boq_pricing.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة التسعير في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
70	View stage: Offer	عرض مرحلة العرض وبياناتها	clients.stage.offer.view	clients	Permission to stage.offer.view in clients module	صلاحية عرض مرحلة العرض وبياناتها في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
71	Act on stage: Offer (record, upload, complete)	تنفيذ إجراءات مرحلة العرض (تسجيل، رفع ملفات، إنهاء)	clients.stage.offer.act	clients	Permission to stage.offer.act in clients module	صلاحية تنفيذ إجراءات مرحلة العرض (تسجيل، رفع ملفات، إنهاء) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
72	Add notes on stage: Offer	إضافة ملاحظات على مرحلة العرض	clients.stage.offer.note	clients	Permission to stage.offer.note in clients module	صلاحية إضافة ملاحظات على مرحلة العرض في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
73	Reassign stage: Offer	تغيير مسؤول مرحلة العرض	clients.stage.offer.reassign	clients	Permission to stage.offer.reassign in clients module	صلاحية تغيير مسؤول مرحلة العرض في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
74	Send client back to stage: Offer	إرجاع العميل إلى مرحلة العرض	clients.stage.offer.rewind	clients	Permission to stage.offer.rewind in clients module	صلاحية إرجاع العميل إلى مرحلة العرض في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
75	End client journey at current stage	إنهاء رحلة العميل عند المرحلة الحالية	clients.end_journey	clients	Permission to end_journey in clients module	صلاحية إنهاء رحلة العميل عند المرحلة الحالية في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
76	Add/restore journey stages	إضافة واستعادة مراحل رحلة العميل	clients.stages.add	clients	Permission to stages.add in clients module	صلاحية إضافة واستعادة مراحل رحلة العميل في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
77	Edit/reorder journey stages	تعديل وترتيب مراحل رحلة العميل	clients.stages.edit	clients	Permission to stages.edit in clients module	صلاحية تعديل وترتيب مراحل رحلة العميل في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
78	Delete journey stages	حذف مراحل رحلة العميل	clients.stages.delete	clients	Permission to stages.delete in clients module	صلاحية حذف مراحل رحلة العميل في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
79	Merge journey stages (needs delete)	دمج مراحل رحلة العميل (مع صلاحية الحذف)	clients.stages.merge	clients	Permission to stages.merge in clients module	صلاحية دمج مراحل رحلة العميل (مع صلاحية الحذف) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
80	Manage client lead stages	إدارة مراحل متابعة العملاء	clients.manage_lead_statuses	clients	Permission to manage_lead_statuses in clients module	صلاحية إدارة مراحل متابعة العملاء في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
81	Manage client unit settings	إدارة إعدادات الوحدات (أنواع وحالات الوحدات)	clients.manage_unit_options	clients	Permission to manage_unit_options in clients module	صلاحية إدارة إعدادات الوحدات (أنواع وحالات الوحدات) في وحدة clients	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
82	View Deals	عرض الصفقات	crm.deals.view	crm	Permission to deals.view in crm module	صلاحية عرض الصفقات في وحدة crm	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
83	Create Deals	إنشاء صفقة	crm.deals.create	crm	Permission to deals.create in crm module	صلاحية إنشاء صفقة في وحدة crm	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
84	Edit Deals	تعديل الصفقات	crm.deals.edit	crm	Permission to deals.edit in crm module	صلاحية تعديل الصفقات في وحدة crm	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
85	Delete Deals	حذف صفقة	crm.deals.delete	crm	Permission to deals.delete in crm module	صلاحية حذف صفقة في وحدة crm	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
86	Create Projects	إنشاء مشاريع	work.projects.create	work	Permission to projects.create in work module	صلاحية إنشاء مشاريع في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
87	Optional project honorarium	إنشاء مشروع دون إلزام بتحديد الأتعاب	work.projects.optional_honorarium	work	Permission to projects.optional_honorarium in work module	صلاحية إنشاء مشروع دون إلزام بتحديد الأتعاب في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
88	View Projects	عرض المشاريع	work.projects.view	work	Permission to projects.view in work module	صلاحية عرض المشاريع في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
89	Edit Projects	تعديل المشاريع	work.projects.edit	work	Permission to projects.edit in work module	صلاحية تعديل المشاريع في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
90	Delete Projects	حذف المشاريع	work.projects.delete	work	Permission to projects.delete in work module	صلاحية حذف المشاريع في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
91	Export Projects	تصدير المشاريع	work.projects.export	work	Permission to projects.export in work module	صلاحية تصدير المشاريع في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
92	Freeze project BOQ and set estimated cost	تجميد مقايسة المشروع وتعديل التكلفة التقديرية	work.projects.boq_freeze	work	Permission to projects.boq_freeze in work module	صلاحية تجميد مقايسة المشروع وتعديل التكلفة التقديرية في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
93	Create Tasks	إنشاء مهام	work.tasks.create	work	Permission to tasks.create in work module	صلاحية إنشاء مهام في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
94	View Tasks	عرض المهام	work.tasks.view	work	Permission to tasks.view in work module	صلاحية عرض المهام في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
95	Edit Tasks	تعديل المهام	work.tasks.edit	work	Permission to tasks.edit in work module	صلاحية تعديل المهام في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
96	Delete Tasks	حذف المهام	work.tasks.delete	work	Permission to tasks.delete in work module	صلاحية حذف المهام في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
97	Export Tasks	تصدير المهام	work.tasks.export	work	Permission to tasks.export in work module	صلاحية تصدير المهام في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
98	Create Contracts	إنشاء عقود	work.contracts.create	work	Permission to contracts.create in work module	صلاحية إنشاء عقود في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
99	View Contracts	عرض العقود	work.contracts.view	work	Permission to contracts.view in work module	صلاحية عرض العقود في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
100	Edit Contracts	تعديل العقود	work.contracts.edit	work	Permission to contracts.edit in work module	صلاحية تعديل العقود في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
101	Delete Contracts	حذف العقود	work.contracts.delete	work	Permission to contracts.delete in work module	صلاحية حذف العقود في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
102	Export Contracts	تصدير العقود	work.contracts.export	work	Permission to contracts.export in work module	صلاحية تصدير العقود في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
103	View Timesheets	عرض سجلات الوقت	work.timesheets.view	work	Permission to timesheets.view in work module	صلاحية عرض سجلات الوقت في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
104	Create Timesheets	إنشاء سجل وقت	work.timesheets.create	work	Permission to timesheets.create in work module	صلاحية إنشاء سجل وقت في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
105	Edit Timesheets	تعديل سجلات الوقت	work.timesheets.edit	work	Permission to timesheets.edit in work module	صلاحية تعديل سجلات الوقت في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
106	Delete Timesheets	حذف سجلات الوقت	work.timesheets.delete	work	Permission to timesheets.delete in work module	صلاحية حذف سجلات الوقت في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
107	Approve Timesheets	اعتماد سجلات الوقت	work.timesheets.approve	work	Permission to timesheets.approve in work module	صلاحية اعتماد سجلات الوقت في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
108	Export Timesheets	تصدير سجلات الوقت	work.timesheets.export	work	Permission to timesheets.export in work module	صلاحية تصدير سجلات الوقت في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
109	View Roadmaps	عرض الخرائط الزمنية	work.roadmap.view	work	Permission to roadmap.view in work module	صلاحية عرض الخرائط الزمنية في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
110	Create Roadmaps	إنشاء خارطة زمنية	work.roadmap.create	work	Permission to roadmap.create in work module	صلاحية إنشاء خارطة زمنية في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
111	Edit Roadmaps	تعديل الخرائط الزمنية	work.roadmap.edit	work	Permission to roadmap.edit in work module	صلاحية تعديل الخرائط الزمنية في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
112	Delete Roadmaps	حذف الخرائط الزمنية	work.roadmap.delete	work	Permission to roadmap.delete in work module	صلاحية حذف الخرائط الزمنية في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
113	Export Roadmaps	تصدير الخرائط الزمنية	work.roadmap.export	work	Permission to roadmap.export in work module	صلاحية تصدير الخرائط الزمنية في وحدة work	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
114	View Branches	عرض الفروع	branches.view	branches	Permission to view in branches module	صلاحية عرض الفروع في وحدة branches	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
115	Create Branches	إنشاء فرع	branches.create	branches	Permission to create in branches module	صلاحية إنشاء فرع في وحدة branches	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
116	Edit Branches	تعديل الفروع	branches.edit	branches	Permission to edit in branches module	صلاحية تعديل الفروع في وحدة branches	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
117	Delete Branches	حذف الفروع	branches.delete	branches	Permission to delete in branches module	صلاحية حذف الفروع في وحدة branches	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
118	Export Branches	تصدير الفروع	branches.export	branches	Permission to export in branches module	صلاحية تصدير الفروع في وحدة branches	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
119	Manage HR Settings	إدارة إعدادات الموارد البشرية	hr.settings.manage	hr	Permission to settings.manage in hr module	صلاحية إدارة إعدادات الموارد البشرية في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
120	Approve Requests For The Direct Manager	الاعتماد مكان المدير المباشر	hr.requests.approve_as_manager	hr	Permission to requests.approve_as_manager in hr module	صلاحية الاعتماد مكان المدير المباشر في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
121	View Recruitment	عرض التوظيف	hr.recruitment.view	hr	Permission to recruitment.view in hr module	صلاحية عرض التوظيف في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
122	View Overtime	عرض الساعات الإضافية	hr.overtime.view	hr	Permission to overtime.view in hr module	صلاحية عرض الساعات الإضافية في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
123	Generate and Approve Overtime	تجميع واعتماد الساعات الإضافية	hr.overtime.approve	hr	Permission to overtime.approve in hr module	صلاحية تجميع واعتماد الساعات الإضافية في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
124	View Salary Adjustments	عرض الإضافات والخصومات	hr.salary_adjustment.view	hr	Permission to salary_adjustment.view in hr module	صلاحية عرض الإضافات والخصومات في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
125	Request Salary Adjustment	طلب إضافة أو خصم على الراتب	hr.salary_adjustment.create	hr	Permission to salary_adjustment.create in hr module	صلاحية طلب إضافة أو خصم على الراتب في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
126	Approve Salary Adjustments	اعتماد الإضافات والخصومات	hr.salary_adjustment.approve	hr	Permission to salary_adjustment.approve in hr module	صلاحية اعتماد الإضافات والخصومات في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
127	Manage Recruitment	إدارة التوظيف	hr.recruitment.manage	hr	Permission to recruitment.manage in hr module	صلاحية إدارة التوظيف في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
128	View Training	عرض التدريب والدورات	hr.training.view	hr	Permission to training.view in hr module	صلاحية عرض التدريب والدورات في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
129	Manage Training And Approve Nominations	إدارة الدورات واعتماد الترشيحات	hr.training.manage	hr	Permission to training.manage in hr module	صلاحية إدارة الدورات واعتماد الترشيحات في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
130	View Penalties	عرض العقوبات	hr.penalties.view	hr	Permission to penalties.view in hr module	صلاحية عرض العقوبات في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
131	Record Penalties And Types	تسجيل العقوبات وإدارة أنواعها	hr.penalties.manage	hr	Permission to penalties.manage in hr module	صلاحية تسجيل العقوبات وإدارة أنواعها في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
132	Create Employees	إنشاء موظفين	hr.employees.create	hr	Permission to employees.create in hr module	صلاحية إنشاء موظفين في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
133	View Employees	عرض الموظفين	hr.employees.view	hr	Permission to employees.view in hr module	صلاحية عرض الموظفين في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
134	Edit Employees	تعديل الموظفين	hr.employees.edit	hr	Permission to employees.edit in hr module	صلاحية تعديل الموظفين في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
135	Delete Employees	حذف الموظفين	hr.employees.delete	hr	Permission to employees.delete in hr module	صلاحية حذف الموظفين في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
136	Export Employees	تصدير الموظفين	hr.employees.export	hr	Permission to employees.export in hr module	صلاحية تصدير الموظفين في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
137	View/copy employee login	عرض ونسخ بيانات دخول الموظف	hr.employees.copy_credentials	hr	Permission to employees.copy_credentials in hr module	صلاحية عرض ونسخ بيانات دخول الموظف في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
138	View Departments	عرض الأقسام	hr.departments.view	hr	Permission to departments.view in hr module	صلاحية عرض الأقسام في وحدة hr	t	2027-01-01 05:54:07	2027-01-01 05:54:07	\N	\N
139	Create Departments	إنشاء قسم	hr.departments.create	hr	Permission to departments.create in hr module	صلاحية إنشاء قسم في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
140	Edit Departments	تعديل الأقسام	hr.departments.edit	hr	Permission to departments.edit in hr module	صلاحية تعديل الأقسام في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
141	Delete Departments	حذف الأقسام	hr.departments.delete	hr	Permission to departments.delete in hr module	صلاحية حذف الأقسام في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
142	Export Departments	تصدير الأقسام	hr.departments.export	hr	Permission to departments.export in hr module	صلاحية تصدير الأقسام في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
143	View Designations	عرض المسميات	hr.designations.view	hr	Permission to designations.view in hr module	صلاحية عرض المسميات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
144	Create Designations	إنشاء مسمى	hr.designations.create	hr	Permission to designations.create in hr module	صلاحية إنشاء مسمى في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
145	Edit Designations	تعديل المسميات	hr.designations.edit	hr	Permission to designations.edit in hr module	صلاحية تعديل المسميات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
146	Delete Designations	حذف المسميات	hr.designations.delete	hr	Permission to designations.delete in hr module	صلاحية حذف المسميات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
147	Export Designations	تصدير المسميات	hr.designations.export	hr	Permission to designations.export in hr module	صلاحية تصدير المسميات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
148	View Shifts	عرض الورديات	hr.shifts.view	hr	Permission to shifts.view in hr module	صلاحية عرض الورديات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
149	Create Shifts	إنشاء وردية	hr.shifts.create	hr	Permission to shifts.create in hr module	صلاحية إنشاء وردية في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
150	Edit Shifts	تعديل الورديات	hr.shifts.edit	hr	Permission to shifts.edit in hr module	صلاحية تعديل الورديات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
151	Delete Shifts	حذف الورديات	hr.shifts.delete	hr	Permission to shifts.delete in hr module	صلاحية حذف الورديات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
152	Export Shifts	تصدير الورديات	hr.shifts.export	hr	Permission to shifts.export in hr module	صلاحية تصدير الورديات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
153	View Leaves	عرض الإجازات	hr.leaves.view	hr	Permission to leaves.view in hr module	صلاحية عرض الإجازات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
154	View All Leaves	عرض كل الإجازات	hr.leaves.view_all	hr	Permission to leaves.view_all in hr module	صلاحية عرض كل الإجازات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
155	Create Leaves	إنشاء إجازة	hr.leaves.create	hr	Permission to leaves.create in hr module	صلاحية إنشاء إجازة في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
156	Edit Leaves	تعديل الإجازات	hr.leaves.edit	hr	Permission to leaves.edit in hr module	صلاحية تعديل الإجازات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
157	Approve Leaves	الموافقة على الإجازات	hr.leaves.approve	hr	Permission to leaves.approve in hr module	صلاحية الموافقة على الإجازات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
158	Delete Leaves	حذف الإجازات	hr.leaves.delete	hr	Permission to leaves.delete in hr module	صلاحية حذف الإجازات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
159	Export Leaves	تصدير الإجازات	hr.leaves.export	hr	Permission to leaves.export in hr module	صلاحية تصدير الإجازات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
160	View Attendance	عرض الحضور	hr.attendance.view	hr	Permission to attendance.view in hr module	صلاحية عرض الحضور في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
161	View All Attendance	عرض كل الحضور	hr.attendance.view_all	hr	Permission to attendance.view_all in hr module	صلاحية عرض كل الحضور في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
162	Self check-in/out attendance	تسجيل حضور/انصراف ذاتي	hr.attendance.checkin	hr	Permission to attendance.checkin in hr module	صلاحية تسجيل حضور/انصراف ذاتي في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
163	Create Attendance	تسجيل حضور	hr.attendance.create	hr	Permission to attendance.create in hr module	صلاحية تسجيل حضور في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
164	Edit Attendance	تعديل الحضور	hr.attendance.edit	hr	Permission to attendance.edit in hr module	صلاحية تعديل الحضور في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
165	Export Attendance	تصدير الحضور	hr.attendance.export	hr	Permission to attendance.export in hr module	صلاحية تصدير الحضور في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
166	View Salaries	عرض الرواتب	hr.salaries.view	hr	Permission to salaries.view in hr module	صلاحية عرض الرواتب في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
167	View All Salaries	عرض كل الرواتب	hr.salaries.view_all	hr	Permission to salaries.view_all in hr module	صلاحية عرض كل الرواتب في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
168	Create Salaries	إنشاء راتب	hr.salaries.create	hr	Permission to salaries.create in hr module	صلاحية إنشاء راتب في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
169	Edit Salaries	تعديل الرواتب	hr.salaries.edit	hr	Permission to salaries.edit in hr module	صلاحية تعديل الرواتب في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
170	Approve Salaries	اعتماد الرواتب	hr.salaries.approve	hr	Permission to salaries.approve in hr module	صلاحية اعتماد الرواتب في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
171	Delete/Cancel Salaries	حذف/إلغاء الرواتب	hr.salaries.delete	hr	Permission to salaries.delete in hr module	صلاحية حذف/إلغاء الرواتب في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
172	Export Salaries	تصدير الرواتب	hr.salaries.export	hr	Permission to salaries.export in hr module	صلاحية تصدير الرواتب في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
173	View Permission Requests	عرض طلبات الأذونات	hr.permission_requests.view	hr	Permission to permission_requests.view in hr module	صلاحية عرض طلبات الأذونات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
174	View All Permission Requests	عرض كل طلبات الأذونات	hr.permission_requests.view_all	hr	Permission to permission_requests.view_all in hr module	صلاحية عرض كل طلبات الأذونات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
175	Approve Permission Requests	الموافقة على طلبات الأذونات	hr.permission_requests.approve	hr	Permission to permission_requests.approve in hr module	صلاحية الموافقة على طلبات الأذونات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
176	View Short Leave	عرض الإجازات القصيرة	hr.short_leave.view	hr	Permission to short_leave.view in hr module	صلاحية عرض الإجازات القصيرة في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
177	View All Short Leave	عرض كل طلبات الإجازات القصيرة	hr.short_leave.view_all	hr	Permission to short_leave.view_all in hr module	صلاحية عرض كل طلبات الإجازات القصيرة في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
178	Approve Short Leave	الموافقة على الإجازات القصيرة	hr.short_leave.approve	hr	Permission to short_leave.approve in hr module	صلاحية الموافقة على الإجازات القصيرة في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
179	View Salary Advance	عرض طلبات السلف	hr.salary_advance.view	hr	Permission to salary_advance.view in hr module	صلاحية عرض طلبات السلف في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
180	View All Salary Advance	عرض كل طلبات السلف	hr.salary_advance.view_all	hr	Permission to salary_advance.view_all in hr module	صلاحية عرض كل طلبات السلف في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
181	Approve Salary Advance	الموافقة على السلف	hr.salary_advance.approve	hr	Permission to salary_advance.approve in hr module	صلاحية الموافقة على السلف في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
182	View Appreciations	عرض التقديرات	hr.appreciations.view	hr	Permission to appreciations.view in hr module	صلاحية عرض التقديرات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
183	Create Appreciations	إضافة تقدير	hr.appreciations.create	hr	Permission to appreciations.create in hr module	صلاحية إضافة تقدير في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
184	Edit Appreciations	تعديل التقديرات	hr.appreciations.edit	hr	Permission to appreciations.edit in hr module	صلاحية تعديل التقديرات في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
185	View Performance	عرض الأداء	hr.performance.view	hr	Permission to performance.view in hr module	صلاحية عرض الأداء في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
186	Manage Performance	إدارة الأداء	hr.performance.manage	hr	Permission to performance.manage in hr module	صلاحية إدارة الأداء في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
187	View HR Dashboard	عرض لوحة الموارد البشرية	hr.dashboard.view	hr	Permission to dashboard.view in hr module	صلاحية عرض لوحة الموارد البشرية في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
188	View HR Reports	عرض تقارير الموارد البشرية	hr.reports.view	hr	Permission to reports.view in hr module	صلاحية عرض تقارير الموارد البشرية في وحدة hr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
189	View KPIs	عرض مؤشرات الأداء	kpis.view	kpis	Permission to view in kpis module	صلاحية عرض مؤشرات الأداء في وحدة kpis	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
190	Create KPIs	إنشاء مؤشرات أداء	kpis.create	kpis	Permission to create in kpis module	صلاحية إنشاء مؤشرات أداء في وحدة kpis	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
191	Edit KPIs	تعديل مؤشرات الأداء	kpis.edit	kpis	Permission to edit in kpis module	صلاحية تعديل مؤشرات الأداء في وحدة kpis	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
192	Delete KPIs	حذف مؤشرات الأداء	kpis.delete	kpis	Permission to delete in kpis module	صلاحية حذف مؤشرات الأداء في وحدة kpis	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
193	Manage KPIs	إدارة مؤشرات الأداء	kpis.manage	kpis	Permission to manage in kpis module	صلاحية إدارة مؤشرات الأداء في وحدة kpis	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
194	Restriction: hide financial amounts	قيد: إخفاء الأرقام المالية	finance.figures.hidden	finance	Permission to figures.hidden in finance module	صلاحية قيد: إخفاء الأرقام المالية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
195	View Finance Dashboard	عرض لوحة المالية	finance.dashboard.view	finance	Permission to dashboard.view in finance module	صلاحية عرض لوحة المالية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
196	View Finance Data of All Branches	عرض بيانات المالية لكل الفروع (بدونها يرى المرتبط بفرع فرعه فقط)	finance.branches.view_all	finance	Permission to branches.view_all in finance module	صلاحية عرض بيانات المالية لكل الفروع (بدونها يرى المرتبط بفرع فرعه فقط) في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
197	View Cost Centers	عرض مراكز التكلفة	finance.cost_centers.view	finance	Permission to cost_centers.view in finance module	صلاحية عرض مراكز التكلفة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
198	Create Cost Centers	إنشاء مركز تكلفة	finance.cost_centers.create	finance	Permission to cost_centers.create in finance module	صلاحية إنشاء مركز تكلفة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
199	Edit Cost Centers	تعديل مراكز التكلفة	finance.cost_centers.edit	finance	Permission to cost_centers.edit in finance module	صلاحية تعديل مراكز التكلفة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
200	Delete Cost Centers	حذف مركز تكلفة	finance.cost_centers.delete	finance	Permission to cost_centers.delete in finance module	صلاحية حذف مركز تكلفة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
201	View Budgets	عرض الموازنات	finance.budgets.view	finance	Permission to budgets.view in finance module	صلاحية عرض الموازنات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
202	Create Budgets	إنشاء موازنة	finance.budgets.create	finance	Permission to budgets.create in finance module	صلاحية إنشاء موازنة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
203	Edit Budgets	تعديل الموازنات	finance.budgets.edit	finance	Permission to budgets.edit in finance module	صلاحية تعديل الموازنات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
204	Delete Budgets	حذف موازنة	finance.budgets.delete	finance	Permission to budgets.delete in finance module	صلاحية حذف موازنة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
205	Approve Budgets	اعتماد الموازنات	finance.budgets.approve	finance	Permission to budgets.approve in finance module	صلاحية اعتماد الموازنات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
206	View Chart of Accounts	عرض دليل الحسابات	finance.chart_of_accounts.view	finance	Permission to chart_of_accounts.view in finance module	صلاحية عرض دليل الحسابات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
207	Create Chart of Accounts	إنشاء حساب	finance.chart_of_accounts.create	finance	Permission to chart_of_accounts.create in finance module	صلاحية إنشاء حساب في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
208	Edit Chart of Accounts	تعديل دليل الحسابات	finance.chart_of_accounts.edit	finance	Permission to chart_of_accounts.edit in finance module	صلاحية تعديل دليل الحسابات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
209	Delete Chart of Accounts	حذف حساب	finance.chart_of_accounts.delete	finance	Permission to chart_of_accounts.delete in finance module	صلاحية حذف حساب في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
210	View Journal Entries	عرض قيود اليومية	finance.journal_entries.view	finance	Permission to journal_entries.view in finance module	صلاحية عرض قيود اليومية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
211	Create Journal Entries	إنشاء قيد	finance.journal_entries.create	finance	Permission to journal_entries.create in finance module	صلاحية إنشاء قيد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
212	Edit Journal Entries	تعديل القيود	finance.journal_entries.edit	finance	Permission to journal_entries.edit in finance module	صلاحية تعديل القيود في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
213	Delete Journal Entries	حذف قيد	finance.journal_entries.delete	finance	Permission to journal_entries.delete in finance module	صلاحية حذف قيد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
214	Manage Journal Entry Line Actions	إدارة إجراءات بنود القيد	finance.journal_entries.line_actions	finance	Permission to journal_entries.line_actions in finance module	صلاحية إدارة إجراءات بنود القيد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
215	View Fiscal Periods	عرض الفترات المالية	finance.fiscal_periods.view	finance	Permission to fiscal_periods.view in finance module	صلاحية عرض الفترات المالية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
216	Create Fiscal Periods	إنشاء فترة	finance.fiscal_periods.create	finance	Permission to fiscal_periods.create in finance module	صلاحية إنشاء فترة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
217	Edit Fiscal Periods	تعديل الفترات	finance.fiscal_periods.edit	finance	Permission to fiscal_periods.edit in finance module	صلاحية تعديل الفترات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
218	Delete Fiscal Periods	حذف الفترة المالية	finance.fiscal_periods.delete	finance	Permission to fiscal_periods.delete in finance module	صلاحية حذف الفترة المالية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
219	Close Fiscal Periods	إغلاق الفترة	finance.fiscal_periods.close	finance	Permission to fiscal_periods.close in finance module	صلاحية إغلاق الفترة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
220	Post In Closed Periods And Reopen	التسجيل في فترة مغلقة وإعادة فتحها	finance.fiscal_periods.post_closed	finance	Permission to fiscal_periods.post_closed in finance module	صلاحية التسجيل في فترة مغلقة وإعادة فتحها في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
221	Create Invoices	إنشاء فواتير	finance.invoices.create	finance	Permission to invoices.create in finance module	صلاحية إنشاء فواتير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
222	View Invoices	عرض الفواتير	finance.invoices.view	finance	Permission to invoices.view in finance module	صلاحية عرض الفواتير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
223	Edit Invoices	تعديل الفواتير	finance.invoices.edit	finance	Permission to invoices.edit in finance module	صلاحية تعديل الفواتير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
224	Delete Invoices	حذف الفواتير	finance.invoices.delete	finance	Permission to invoices.delete in finance module	صلاحية حذف الفواتير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
225	Export Invoices	تصدير الفواتير	finance.invoices.export	finance	Permission to invoices.export in finance module	صلاحية تصدير الفواتير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
226	View Estimates	عرض التقديرات	finance.estimates.view	finance	Permission to estimates.view in finance module	صلاحية عرض التقديرات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
227	Create Estimates	إنشاء تقدير	finance.estimates.create	finance	Permission to estimates.create in finance module	صلاحية إنشاء تقدير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
228	Edit Estimates	تعديل التقديرات	finance.estimates.edit	finance	Permission to estimates.edit in finance module	صلاحية تعديل التقديرات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
229	Delete Estimates	حذف التقدير	finance.estimates.delete	finance	Permission to estimates.delete in finance module	صلاحية حذف التقدير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
230	View Proposals	عرض المقترحات	finance.proposals.view	finance	Permission to proposals.view in finance module	صلاحية عرض المقترحات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
231	Create Proposals	إنشاء مقترح	finance.proposals.create	finance	Permission to proposals.create in finance module	صلاحية إنشاء مقترح في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
232	Edit Proposals	تعديل المقترحات	finance.proposals.edit	finance	Permission to proposals.edit in finance module	صلاحية تعديل المقترحات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
233	Delete Proposals	حذف المقترحات	finance.proposals.delete	finance	Permission to proposals.delete in finance module	صلاحية حذف المقترحات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
234	View Price Quotes	عرض عروض الأسعار	finance.price_quotes.view	finance	Permission to price_quotes.view in finance module	صلاحية عرض عروض الأسعار في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
235	Create Price Quotes	إنشاء عرض سعر	finance.price_quotes.create	finance	Permission to price_quotes.create in finance module	صلاحية إنشاء عرض سعر في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
236	Edit Price Quotes	تعديل عروض الأسعار	finance.price_quotes.edit	finance	Permission to price_quotes.edit in finance module	صلاحية تعديل عروض الأسعار في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
237	Delete Price Quotes	حذف عرض سعر	finance.price_quotes.delete	finance	Permission to price_quotes.delete in finance module	صلاحية حذف عرض سعر في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
238	Use 3D offer design	استخدام تصميم عرض 3D	finance.price_quotes.offer3d	finance	Permission to price_quotes.offer3d in finance module	صلاحية استخدام تصميم عرض 3D في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
239	Add 3D offer section	إضافة بند/قسم في عرض 3D	finance.price_quotes.offer3d.sections.add	finance	Permission to price_quotes.offer3d.sections.add in finance module	صلاحية إضافة بند/قسم في عرض 3D في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
240	Edit 3D offer sections	تعديل أقسام عرض 3D	finance.price_quotes.offer3d.sections.edit	finance	Permission to price_quotes.offer3d.sections.edit in finance module	صلاحية تعديل أقسام عرض 3D في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
241	Delete 3D offer section	حذف قسم من عرض 3D	finance.price_quotes.offer3d.sections.delete	finance	Permission to price_quotes.offer3d.sections.delete in finance module	صلاحية حذف قسم من عرض 3D في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
242	View Government Invoices	عرض الفواتير الحكومية	finance.government_invoices.view	finance	Permission to government_invoices.view in finance module	صلاحية عرض الفواتير الحكومية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
243	Create Government Invoices	إنشاء فاتورة حكومية	finance.government_invoices.create	finance	Permission to government_invoices.create in finance module	صلاحية إنشاء فاتورة حكومية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
244	Edit Government Invoices	تعديل الفواتير الحكومية	finance.government_invoices.edit	finance	Permission to government_invoices.edit in finance module	صلاحية تعديل الفواتير الحكومية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
245	Delete Government Invoices	حذف الفاتورة الحكومية	finance.government_invoices.delete	finance	Permission to government_invoices.delete in finance module	صلاحية حذف الفاتورة الحكومية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
246	View Credit Notes	عرض إشعارات الائتمان	finance.credit_notes.view	finance	Permission to credit_notes.view in finance module	صلاحية عرض إشعارات الائتمان في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
247	Create Credit Notes	إنشاء إشعار ائتمان	finance.credit_notes.create	finance	Permission to credit_notes.create in finance module	صلاحية إنشاء إشعار ائتمان في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
248	Edit Credit Notes	تعديل إشعارات الائتمان	finance.credit_notes.edit	finance	Permission to credit_notes.edit in finance module	صلاحية تعديل إشعارات الائتمان في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
249	Delete Credit Notes	حذف إشعار ائتمان	finance.credit_notes.delete	finance	Permission to credit_notes.delete in finance module	صلاحية حذف إشعار ائتمان في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
250	View Payments	عرض المدفوعات	finance.payments.view	finance	Permission to payments.view in finance module	صلاحية عرض المدفوعات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
251	Create Payments	إنشاء دفعة	finance.payments.create	finance	Permission to payments.create in finance module	صلاحية إنشاء دفعة في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
252	Edit Payments	تعديل المدفوعات	finance.payments.edit	finance	Permission to payments.edit in finance module	صلاحية تعديل المدفوعات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
253	Delete Payments	حذف المدفوعات	finance.payments.delete	finance	Permission to payments.delete in finance module	صلاحية حذف المدفوعات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
254	Approve Payments	الموافقة على المدفوعات	finance.payments.approve	finance	Permission to payments.approve in finance module	صلاحية الموافقة على المدفوعات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
255	View Vouchers	عرض سندات القبض والصرف	finance.vouchers.view	finance	Permission to vouchers.view in finance module	صلاحية عرض سندات القبض والصرف في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
256	Edit Voucher Book Number	تعديل رقم دفتر السند	finance.vouchers.edit	finance	Permission to vouchers.edit in finance module	صلاحية تعديل رقم دفتر السند في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
257	View Supplier Payments	عرض دفعات الموردين	finance.supplier_payments.view	finance	Permission to supplier_payments.view in finance module	صلاحية عرض دفعات الموردين في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
258	Create Supplier Payments	إنشاء دفعة مورد	finance.supplier_payments.create	finance	Permission to supplier_payments.create in finance module	صلاحية إنشاء دفعة مورد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
259	Delete Supplier Payments	حذف دفعة مورد	finance.supplier_payments.delete	finance	Permission to supplier_payments.delete in finance module	صلاحية حذف دفعة مورد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
260	View Supplier Accounts	عرض حسابات الموردين والمقاولين	finance.suppliers.view	finance	Permission to suppliers.view in finance module	صلاحية عرض حسابات الموردين والمقاولين في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
261	Create Suppliers And Subcontractors	إضافة مورد أو مقاول من الحسابات	finance.suppliers.create	finance	Permission to suppliers.create in finance module	صلاحية إضافة مورد أو مقاول من الحسابات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
262	Create And Edit Supplier Invoices	تسجيل وتعديل فواتير الموردين	finance.supplier_invoices.create	finance	Permission to supplier_invoices.create in finance module	صلاحية تسجيل وتعديل فواتير الموردين في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
263	Delete Supplier Invoices	حذف فاتورة مورد	finance.supplier_invoices.delete	finance	Permission to supplier_invoices.delete in finance module	صلاحية حذف فاتورة مورد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
264	View Progress Claims	عرض المستخلصات	finance.progress_claims.view	finance	Permission to progress_claims.view in finance module	صلاحية عرض المستخلصات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
265	Create Progress Claims	إنشاء مستخلص	finance.progress_claims.create	finance	Permission to progress_claims.create in finance module	صلاحية إنشاء مستخلص في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
266	Edit Progress Claims	تعديل المستخلصات وتقديمها	finance.progress_claims.edit	finance	Permission to progress_claims.edit in finance module	صلاحية تعديل المستخلصات وتقديمها في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
267	Delete Progress Claims	حذف مسودة مستخلص	finance.progress_claims.delete	finance	Permission to progress_claims.delete in finance module	صلاحية حذف مسودة مستخلص في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
268	Approve Progress Claims	اعتماد المستخلصات وإلغاؤها والإفراج عن المحتجز	finance.progress_claims.approve	finance	Permission to progress_claims.approve in finance module	صلاحية اعتماد المستخلصات وإلغاؤها والإفراج عن المحتجز في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
269	View Liabilities	عرض الالتزامات	finance.liabilities.view	finance	Permission to liabilities.view in finance module	صلاحية عرض الالتزامات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
270	Create Liabilities	إضافة التزام	finance.liabilities.create	finance	Permission to liabilities.create in finance module	صلاحية إضافة التزام في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
271	Edit Liabilities	تعديل الالتزامات	finance.liabilities.edit	finance	Permission to liabilities.edit in finance module	صلاحية تعديل الالتزامات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
272	Delete Liabilities	حذف التزام	finance.liabilities.delete	finance	Permission to liabilities.delete in finance module	صلاحية حذف التزام في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
273	Pay Liabilities	سداد الالتزامات	finance.liabilities.pay	finance	Permission to liabilities.pay in finance module	صلاحية سداد الالتزامات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
274	View Treasury Movement	عرض حركة الخزائن والبنوك	finance.treasury.view	finance	Permission to treasury.view in finance module	صلاحية عرض حركة الخزائن والبنوك في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
275	Create Cash Transfers	تسجيل إيداع أو سحب أو تحويل	finance.treasury.create	finance	Permission to treasury.create in finance module	صلاحية تسجيل إيداع أو سحب أو تحويل في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
276	Delete Cash Transfers	حذف تحويل	finance.treasury.delete	finance	Permission to treasury.delete in finance module	صلاحية حذف تحويل في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
277	View Cheques	عرض الشيكات	finance.cheques.view	finance	Permission to cheques.view in finance module	صلاحية عرض الشيكات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
278	Create Cheques	تسجيل شيك	finance.cheques.create	finance	Permission to cheques.create in finance module	صلاحية تسجيل شيك في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
279	Edit Cheques	تعديل الشيكات وتحصيلها وصرفها	finance.cheques.edit	finance	Permission to cheques.edit in finance module	صلاحية تعديل الشيكات وتحصيلها وصرفها في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
280	Delete Cheques	حذف شيك	finance.cheques.delete	finance	Permission to cheques.delete in finance module	صلاحية حذف شيك في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
281	View Facilities, Guarantees And LCs	عرض التسهيلات والضمانات والاعتمادات	finance.bank_instruments.view	finance	Permission to bank_instruments.view in finance module	صلاحية عرض التسهيلات والضمانات والاعتمادات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
282	Create Facilities, Guarantees And LCs	إضافة تسهيل أو ضمان أو اعتماد	finance.bank_instruments.create	finance	Permission to bank_instruments.create in finance module	صلاحية إضافة تسهيل أو ضمان أو اعتماد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
283	Edit Facilities, Guarantees And LCs	تعديل التسهيلات والضمانات والاعتمادات وحركاتها	finance.bank_instruments.edit	finance	Permission to bank_instruments.edit in finance module	صلاحية تعديل التسهيلات والضمانات والاعتمادات وحركاتها في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
284	Delete Facilities, Guarantees And LCs	حذف تسهيل أو ضمان أو اعتماد	finance.bank_instruments.delete	finance	Permission to bank_instruments.delete in finance module	صلاحية حذف تسهيل أو ضمان أو اعتماد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
285	View Bank Accounts	عرض الحسابات المصرفية	finance.bank_accounts.view	finance	Permission to bank_accounts.view in finance module	صلاحية عرض الحسابات المصرفية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
286	Create Bank Accounts	إنشاء حساب مصرفي	finance.bank_accounts.create	finance	Permission to bank_accounts.create in finance module	صلاحية إنشاء حساب مصرفي في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
287	Edit Bank Accounts	تعديل الحسابات المصرفية	finance.bank_accounts.edit	finance	Permission to bank_accounts.edit in finance module	صلاحية تعديل الحسابات المصرفية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
288	Delete Bank Accounts	حذف الحساب المصرفي	finance.bank_accounts.delete	finance	Permission to bank_accounts.delete in finance module	صلاحية حذف الحساب المصرفي في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
289	View Expenses	عرض المصروفات	finance.expenses.view	finance	Permission to expenses.view in finance module	صلاحية عرض المصروفات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
290	Create Expenses	إنشاء مصروف	finance.expenses.create	finance	Permission to expenses.create in finance module	صلاحية إنشاء مصروف في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
291	Edit Expenses	تعديل المصروفات	finance.expenses.edit	finance	Permission to expenses.edit in finance module	صلاحية تعديل المصروفات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
292	Delete Expenses	حذف مصروف	finance.expenses.delete	finance	Permission to expenses.delete in finance module	صلاحية حذف مصروف في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
293	Approve Expenses	اعتماد المصروفات	finance.expenses.approve	finance	Permission to expenses.approve in finance module	صلاحية اعتماد المصروفات في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
294	View Custodies	عرض العهد	finance.custodies.view	finance	Permission to custodies.view in finance module	صلاحية عرض العهد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
295	Create Custodies	إنشاء عهد	finance.custodies.create	finance	Permission to custodies.create in finance module	صلاحية إنشاء عهد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
296	Activate custody on create (no admin wait)	تفعيل العهدة عند الإنشاء دون انتظار أدمن	finance.custodies.activate_on_create	finance	Permission to custodies.activate_on_create in finance module	صلاحية تفعيل العهدة عند الإنشاء دون انتظار أدمن في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
297	Edit Custodies	تعديل العهد	finance.custodies.edit	finance	Permission to custodies.edit in finance module	صلاحية تعديل العهد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
298	Approve Custodies	الموافقة على العهد	finance.custodies.approve	finance	Permission to custodies.approve in finance module	صلاحية الموافقة على العهد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
299	Delete Custodies	حذف العهد	finance.custodies.delete	finance	Permission to custodies.delete in finance module	صلاحية حذف العهد في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
300	View Reconciliations	عرض التسويات المصرفية	finance.reconciliations.view	finance	Permission to reconciliations.view in finance module	صلاحية عرض التسويات المصرفية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
301	Create Reconciliations	إنشاء تسوية	finance.reconciliations.create	finance	Permission to reconciliations.create in finance module	صلاحية إنشاء تسوية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
302	View Finance Reports	عرض التقارير المالية	finance.reports.view	finance	Permission to reports.view in finance module	صلاحية عرض التقارير المالية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
303	Export Finance Reports	تصدير التقارير المالية	finance.reports.export	finance	Permission to reports.export in finance module	صلاحية تصدير التقارير المالية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
304	View Petty Cash	عرض الصندوق الصغير	finance.petty_cash.view	finance	Permission to petty_cash.view in finance module	صلاحية عرض الصندوق الصغير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
305	Create Petty Cash	إنشاء صندوق صغير	finance.petty_cash.create	finance	Permission to petty_cash.create in finance module	صلاحية إنشاء صندوق صغير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
306	Edit Petty Cash	تعديل الصندوق الصغير	finance.petty_cash.edit	finance	Permission to petty_cash.edit in finance module	صلاحية تعديل الصندوق الصغير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
307	Delete Petty Cash	حذف الصندوق الصغير	finance.petty_cash.delete	finance	Permission to petty_cash.delete in finance module	صلاحية حذف الصندوق الصغير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
308	Approve Petty Cash	اعتماد الصندوق الصغير	finance.petty_cash.approve	finance	Permission to petty_cash.approve in finance module	صلاحية اعتماد الصندوق الصغير في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
309	View Client Files	عرض ملفات العملاء	finance.client_files.view	finance	Permission to client_files.view in finance module	صلاحية عرض ملفات العملاء في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
310	Create Client Files	إنشاء ملف عميل	finance.client_files.create	finance	Permission to client_files.create in finance module	صلاحية إنشاء ملف عميل في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
311	Edit Client Files	تعديل ملفات العملاء	finance.client_files.edit	finance	Permission to client_files.edit in finance module	صلاحية تعديل ملفات العملاء في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
312	Delete Client Files	حذف ملف عميل	finance.client_files.delete	finance	Permission to client_files.delete in finance module	صلاحية حذف ملف عميل في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
313	Set Client File Honorarium	تحديد أتعاب ملف التسوية	finance.client_files.set_honorarium	finance	Permission to client_files.set_honorarium in finance module	صلاحية تحديد أتعاب ملف التسوية في وحدة finance	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
314	Create Items	إنشاء عناصر	inventory.items.create	inventory	Permission to items.create in inventory module	صلاحية إنشاء عناصر في وحدة inventory	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
315	View Items	عرض العناصر	inventory.items.view	inventory	Permission to items.view in inventory module	صلاحية عرض العناصر في وحدة inventory	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
316	Edit Items	تعديل العناصر	inventory.items.edit	inventory	Permission to items.edit in inventory module	صلاحية تعديل العناصر في وحدة inventory	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
317	Delete Items	حذف العناصر	inventory.items.delete	inventory	Permission to items.delete in inventory module	صلاحية حذف العناصر في وحدة inventory	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
318	View Warehouses	عرض المخازن	warehouses.main.view	warehouses	Permission to main.view in warehouses module	صلاحية عرض المخازن في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
319	Create Warehouses	إنشاء مخزن	warehouses.main.create	warehouses	Permission to main.create in warehouses module	صلاحية إنشاء مخزن في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
320	Edit Warehouses	تعديل المخازن	warehouses.main.edit	warehouses	Permission to main.edit in warehouses module	صلاحية تعديل المخازن في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
321	Delete Warehouses	حذف المخازن	warehouses.main.delete	warehouses	Permission to main.delete in warehouses module	صلاحية حذف المخازن في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
322	View Warehouse Items	عرض أصناف المخازن	warehouses.items.view	warehouses	Permission to items.view in warehouses module	صلاحية عرض أصناف المخازن في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
323	Create Warehouse Items	إضافة صنف	warehouses.items.create	warehouses	Permission to items.create in warehouses module	صلاحية إضافة صنف في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
324	Edit Warehouse Items	تعديل الأصناف	warehouses.items.edit	warehouses	Permission to items.edit in warehouses module	صلاحية تعديل الأصناف في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
325	Delete Warehouse Items	حذف الأصناف	warehouses.items.delete	warehouses	Permission to items.delete in warehouses module	صلاحية حذف الأصناف في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
326	View Stock Movements	عرض حركة المخزون	warehouses.movements.view	warehouses	Permission to movements.view in warehouses module	صلاحية عرض حركة المخزون في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
327	Create Stock Movement	تسجيل حركة	warehouses.movements.create	warehouses	Permission to movements.create in warehouses module	صلاحية تسجيل حركة في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
328	View Transfers	عرض التحويلات	warehouses.transfers.view	warehouses	Permission to transfers.view in warehouses module	صلاحية عرض التحويلات في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
329	Create Transfer	تحويل	warehouses.transfers.create	warehouses	Permission to transfers.create in warehouses module	صلاحية تحويل في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
330	View Damage Records	عرض التالف	warehouses.damage.view	warehouses	Permission to damage.view in warehouses module	صلاحية عرض التالف في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
331	Create Damage Record	تسجيل تالف	warehouses.damage.create	warehouses	Permission to damage.create in warehouses module	صلاحية تسجيل تالف في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
332	Approve Damage	اعتماد التالف	warehouses.damage.approve	warehouses	Permission to damage.approve in warehouses module	صلاحية اعتماد التالف في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
333	View Stock Count	عرض الجرد	warehouses.count.view	warehouses	Permission to count.view in warehouses module	صلاحية عرض الجرد في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
334	Create Stock Count	إنشاء جرد وإدخال الكميات	warehouses.count.create	warehouses	Permission to count.create in warehouses module	صلاحية إنشاء جرد وإدخال الكميات في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
335	Approve Stock Count	اعتماد الجرد	warehouses.count.approve	warehouses	Permission to count.approve in warehouses module	صلاحية اعتماد الجرد في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
336	View Suppliers	عرض الموردين	warehouses.suppliers.view	warehouses	Permission to suppliers.view in warehouses module	صلاحية عرض الموردين في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
337	Create Suppliers	إضافة مورد	warehouses.suppliers.create	warehouses	Permission to suppliers.create in warehouses module	صلاحية إضافة مورد في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
338	Edit Suppliers	تعديل الموردين	warehouses.suppliers.edit	warehouses	Permission to suppliers.edit in warehouses module	صلاحية تعديل الموردين في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
339	Delete Suppliers	حذف الموردين	warehouses.suppliers.delete	warehouses	Permission to suppliers.delete in warehouses module	صلاحية حذف الموردين في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
340	View Supply Orders	عرض أوامر التوريد	warehouses.supply_orders.view	warehouses	Permission to supply_orders.view in warehouses module	صلاحية عرض أوامر التوريد في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
341	Edit Supply Orders	تعديل أوامر التوريد	warehouses.supply_orders.edit	warehouses	Permission to supply_orders.edit in warehouses module	صلاحية تعديل أوامر التوريد في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
342	Delete Supply Orders	حذف أوامر التوريد	warehouses.supply_orders.delete	warehouses	Permission to supply_orders.delete in warehouses module	صلاحية حذف أوامر التوريد في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
343	View Inventory Reports	عرض تقارير المخزون	warehouses.reports.view	warehouses	Permission to reports.view in warehouses module	صلاحية عرض تقارير المخزون في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
344	Export Inventory Reports	تصدير تقارير المخزون	warehouses.reports.export	warehouses	Permission to reports.export in warehouses module	صلاحية تصدير تقارير المخزون في وحدة warehouses	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
345	View Assets	عرض الأصول	assets.main.view	assets	Permission to main.view in assets module	صلاحية عرض الأصول في وحدة assets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
346	Create Assets	إنشاء أصل	assets.main.create	assets	Permission to main.create in assets module	صلاحية إنشاء أصل في وحدة assets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
347	Edit Assets	تعديل الأصول	assets.main.edit	assets	Permission to main.edit in assets module	صلاحية تعديل الأصول في وحدة assets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
348	Delete Assets	حذف الأصول	assets.main.delete	assets	Permission to main.delete in assets module	صلاحية حذف الأصول في وحدة assets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
349	Assign Assets	تعيين الأصول	assets.main.assign	assets	Permission to main.assign in assets module	صلاحية تعيين الأصول في وحدة assets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
350	Depreciate Assets	إهلاك الأصول وإضافاتها	assets.main.depreciate	assets	Permission to main.depreciate in assets module	صلاحية إهلاك الأصول وإضافاتها في وحدة assets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
351	View Vehicles	عرض المركبات	transport.vehicles.view	transport	Permission to vehicles.view in transport module	صلاحية عرض المركبات في وحدة transport	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
352	Create Vehicles	إنشاء مركبة	transport.vehicles.create	transport	Permission to vehicles.create in transport module	صلاحية إنشاء مركبة في وحدة transport	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
353	Edit Vehicles	تعديل المركبات	transport.vehicles.edit	transport	Permission to vehicles.edit in transport module	صلاحية تعديل المركبات في وحدة transport	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
354	Delete Vehicles	حذف مركبة	transport.vehicles.delete	transport	Permission to vehicles.delete in transport module	صلاحية حذف مركبة في وحدة transport	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
355	View Trips	عرض الرحلات	transport.trips.view	transport	Permission to trips.view in transport module	صلاحية عرض الرحلات في وحدة transport	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
356	Create Trips	إنشاء رحلة	transport.trips.create	transport	Permission to trips.create in transport module	صلاحية إنشاء رحلة في وحدة transport	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
357	Edit Trips	تعديل الرحلات	transport.trips.edit	transport	Permission to trips.edit in transport module	صلاحية تعديل الرحلات في وحدة transport	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
358	Delete Trips	حذف رحلة	transport.trips.delete	transport	Permission to trips.delete in transport module	صلاحية حذف رحلة في وحدة transport	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
359	View Calendar	عرض التقويم	calendar.view	calendar	Permission to view in calendar module	صلاحية عرض التقويم في وحدة calendar	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
360	Create Calendar Events	إنشاء حدث	calendar.create	calendar	Permission to create in calendar module	صلاحية إنشاء حدث في وحدة calendar	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
361	Edit Calendar Events	تعديل الأحداث	calendar.edit	calendar	Permission to edit in calendar module	صلاحية تعديل الأحداث في وحدة calendar	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
362	Delete Calendar Events	حذف الأحداث	calendar.delete	calendar	Permission to delete in calendar module	صلاحية حذف الأحداث في وحدة calendar	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
363	View Tickets	عرض الشكاوي	tickets.view	tickets	Permission to view in tickets module	صلاحية عرض الشكاوي في وحدة tickets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
364	View All Tickets	عرض كل الشكاوي	tickets.view_all	tickets	Permission to view_all in tickets module	صلاحية عرض كل الشكاوي في وحدة tickets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
365	Create Tickets	إنشاء شكوى	tickets.create	tickets	Permission to create in tickets module	صلاحية إنشاء شكوى في وحدة tickets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
366	Edit Tickets	تعديل الشكاوي	tickets.edit	tickets	Permission to edit in tickets module	صلاحية تعديل الشكاوي في وحدة tickets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
367	Delete Tickets	حذف الشكاوي	tickets.delete	tickets	Permission to delete in tickets module	صلاحية حذف الشكاوي في وحدة tickets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
368	Export Tickets	تصدير الشكاوي	tickets.export	tickets	Permission to export in tickets module	صلاحية تصدير الشكاوي في وحدة tickets	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
369	View QR Codes	عرض رموز QR	qr.view	qr	Permission to view in qr module	صلاحية عرض رموز QR في وحدة qr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
370	Create QR Codes	إنشاء رمز QR	qr.create	qr	Permission to create in qr module	صلاحية إنشاء رمز QR في وحدة qr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
371	Edit QR Codes	تعديل الرموز	qr.edit	qr	Permission to edit in qr module	صلاحية تعديل الرموز في وحدة qr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
372	Delete QR Codes	حذف الرموز	qr.delete	qr	Permission to delete in qr module	صلاحية حذف الرموز في وحدة qr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
373	Export QR Codes	تصدير رموز QR	qr.export	qr	Permission to export in qr module	صلاحية تصدير رموز QR في وحدة qr	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
374	View Reports	عرض التقارير الشاملة	reports.view	reports	Permission to view in reports module	صلاحية عرض التقارير الشاملة في وحدة reports	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
375	Export Reports	تصدير التقارير	reports.export	reports	Permission to export in reports module	صلاحية تصدير التقارير في وحدة reports	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
376	View Roles	عرض الأدوار	settings.roles.view	settings	Permission to roles.view in settings module	صلاحية عرض الأدوار في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
377	Create Roles	إنشاء أدوار	settings.roles.create	settings	Permission to roles.create in settings module	صلاحية إنشاء أدوار في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
378	Edit Roles	تعديل الأدوار	settings.roles.edit	settings	Permission to roles.edit in settings module	صلاحية تعديل الأدوار في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
379	Delete Roles	حذف الأدوار	settings.roles.delete	settings	Permission to roles.delete in settings module	صلاحية حذف الأدوار في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
380	Manage Roles	إدارة الأدوار	settings.roles.manage	settings	Permission to roles.manage in settings module	صلاحية إدارة الأدوار في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
381	View Permissions	عرض الصلاحيات	settings.permissions.view	settings	Permission to permissions.view in settings module	صلاحية عرض الصلاحيات في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
382	Manage Permissions	إدارة الصلاحيات	settings.permissions.manage	settings	Permission to permissions.manage in settings module	صلاحية إدارة الصلاحيات في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
383	View System Settings	عرض إعدادات النظام	settings.system.view	settings	Permission to system.view in settings module	صلاحية عرض إعدادات النظام في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
384	Edit System Settings	تعديل إعدادات النظام	settings.system.edit	settings	Permission to system.edit in settings module	صلاحية تعديل إعدادات النظام في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
385	Restore Deleted Records	سلة المحذوفات والاستعادة منها	settings.trash.restore	settings	Permission to trash.restore in settings module	صلاحية سلة المحذوفات والاستعادة منها في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
386	View AI ERP Brain	عرض ذكاء النظام (AI ERP Brain)	settings.ai_brain.view	settings	Permission to ai_brain.view in settings module	صلاحية عرض ذكاء النظام (AI ERP Brain) في وحدة settings	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
387	View Users	عرض المستخدمين	users.view	users	Permission to view in users module	صلاحية عرض المستخدمين في وحدة users	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
388	Create Users	إنشاء مستخدم	users.create	users	Permission to create in users module	صلاحية إنشاء مستخدم في وحدة users	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
389	Edit Users	تعديل المستخدمين	users.edit	users	Permission to edit in users module	صلاحية تعديل المستخدمين في وحدة users	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
390	Delete Users	حذف المستخدمين	users.delete	users	Permission to delete in users module	صلاحية حذف المستخدمين في وحدة users	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
391	Export Users	تصدير المستخدمين	users.export	users	Permission to export in users module	صلاحية تصدير المستخدمين في وحدة users	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
392	View Audit Logs	عرض سجل التدقيق	audit_logs.view	audit_logs	Permission to view in audit_logs module	صلاحية عرض سجل التدقيق في وحدة audit_logs	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
393	View Dashboard	عرض لوحة التحكم	dashboard.view	dashboard	Permission to view in dashboard module	صلاحية عرض لوحة التحكم في وحدة dashboard	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
394	View Notifications	عرض الإشعارات	notifications.view	notifications	Permission to view in notifications module	صلاحية عرض الإشعارات في وحدة notifications	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
395	View Sensitive API Health	عرض فحوصات صحة API التفصيلية	api.health.sensitive	api	Permission to health.sensitive in api module	صلاحية عرض فحوصات صحة API التفصيلية في وحدة api	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
396	View Website Content Hub	عرض مركز محتوى الموقع (الصفحة الرئيسية)	landing.content.view	landing	Permission to content.view in landing module	صلاحية عرض مركز محتوى الموقع (الصفحة الرئيسية) في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
397	View Landing Contacts	عرض رسائل الموقع	landing.contacts.view	landing	Permission to contacts.view in landing module	صلاحية عرض رسائل الموقع في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
398	Edit Landing Contacts	تعديل رسائل الموقع	landing.contacts.edit	landing	Permission to contacts.edit in landing module	صلاحية تعديل رسائل الموقع في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
399	Delete Landing Contacts	حذف رسائل الموقع	landing.contacts.delete	landing	Permission to contacts.delete in landing module	صلاحية حذف رسائل الموقع في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
400	View Landing Trust Section	عرض قسم يثق بنا (اللاندينغ)	landing.trusted.view	landing	Permission to trusted.view in landing module	صلاحية عرض قسم يثق بنا (اللاندينغ) في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
401	Create Landing Trust Items	إضافة شعارات قسم يثق بنا	landing.trusted.create	landing	Permission to trusted.create in landing module	صلاحية إضافة شعارات قسم يثق بنا في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
402	Edit Landing Trust Section	تعديل قسم يثق بنا والشعارات	landing.trusted.edit	landing	Permission to trusted.edit in landing module	صلاحية تعديل قسم يثق بنا والشعارات في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
403	Delete Landing Trust Items	حذف عناصر قسم يثق بنا	landing.trusted.delete	landing	Permission to trusted.delete in landing module	صلاحية حذف عناصر قسم يثق بنا في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
404	View Landing Footer & Map Settings	عرض إعدادات الفوتر والخريطة (اللاندينغ)	landing.footer.view	landing	Permission to footer.view in landing module	صلاحية عرض إعدادات الفوتر والخريطة (اللاندينغ) في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
405	Edit Landing Footer & Map Settings	تعديل الفوتر وخريطة الموقع العام	landing.footer.edit	landing	Permission to footer.edit in landing module	صلاحية تعديل الفوتر وخريطة الموقع العام في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
406	View Landing Stats Section	عرض إدارة قسم أرقامنا تتحدث	landing.stats.view	landing	Permission to stats.view in landing module	صلاحية عرض إدارة قسم أرقامنا تتحدث في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
407	Edit Landing Stats Section	تعديل عنوان القسم وشريط الثقة	landing.stats.edit	landing	Permission to stats.edit in landing module	صلاحية تعديل عنوان القسم وشريط الثقة في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
408	Create Landing Stats Items	إضافة بطاقة إحصائية	landing.stats.create	landing	Permission to stats.create in landing module	صلاحية إضافة بطاقة إحصائية في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
409	Delete Landing Stats Items	حذف بطاقة إحصائية	landing.stats.delete	landing	Permission to stats.delete in landing module	صلاحية حذف بطاقة إحصائية في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
410	View Landing Page Content	عرض إدارة محتوى الصفحة الرئيسية (هيرو، من نحن، لماذا نحن، منهجية…)	landing.about.view	landing	Permission to about.view in landing module	صلاحية عرض إدارة محتوى الصفحة الرئيسية (هيرو، من نحن، لماذا نحن، منهجية…) في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
411	Edit Landing Page Content	تعديل نصوص الصفحة الرئيسية والأيقونات	landing.about.edit	landing	Permission to about.edit in landing module	صلاحية تعديل نصوص الصفحة الرئيسية والأيقونات في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
412	Create Landing Page Feature/Process Items	إضافة ميزات أو خطوات عمل على اللاندينغ	landing.about.create	landing	Permission to about.create in landing module	صلاحية إضافة ميزات أو خطوات عمل على اللاندينغ في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
413	Delete Landing Page Feature/Process Items	حذف ميزات أو خطوات عمل من اللاندينغ	landing.about.delete	landing	Permission to about.delete in landing module	صلاحية حذف ميزات أو خطوات عمل من اللاندينغ في وحدة landing	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
414	View Site Contact Info	عرض معلومات الاتصال بالموقع	site.contact_infos.view	site	Permission to contact_infos.view in site module	صلاحية عرض معلومات الاتصال بالموقع في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
415	Create Site Contact Info	إضافة معلومات اتصال	site.contact_infos.create	site	Permission to contact_infos.create in site module	صلاحية إضافة معلومات اتصال في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
416	Edit Site Contact Info	تعديل معلومات الاتصال	site.contact_infos.edit	site	Permission to contact_infos.edit in site module	صلاحية تعديل معلومات الاتصال في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
417	Delete Site Contact Info	حذف معلومات الاتصال	site.contact_infos.delete	site	Permission to contact_infos.delete in site module	صلاحية حذف معلومات الاتصال في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
418	View Site Services	عرض خدمات الموقع	site.services.view	site	Permission to services.view in site module	صلاحية عرض خدمات الموقع في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
419	Create Site Services	إضافة خدمة	site.services.create	site	Permission to services.create in site module	صلاحية إضافة خدمة في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
420	Edit Site Services	تعديل الخدمات	site.services.edit	site	Permission to services.edit in site module	صلاحية تعديل الخدمات في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
421	Delete Site Services	حذف الخدمات	site.services.delete	site	Permission to services.delete in site module	صلاحية حذف الخدمات في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
422	View Resource Articles	عرض مقالات الموقع والموارد	site.resource_articles.view	site	Permission to resource_articles.view in site module	صلاحية عرض مقالات الموقع والموارد في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
423	Create Resource Articles	إضافة مقال	site.resource_articles.create	site	Permission to resource_articles.create in site module	صلاحية إضافة مقال في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
424	Edit Resource Articles	تعديل المقالات	site.resource_articles.edit	site	Permission to resource_articles.edit in site module	صلاحية تعديل المقالات في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
425	Delete Resource Articles	حذف المقالات	site.resource_articles.delete	site	Permission to resource_articles.delete in site module	صلاحية حذف المقالات في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
426	Edit Blog Section on Landing	تعديل عنوان ووصف قسم المقالات على اللاندينغ	site.blog_settings.edit	site	Permission to blog_settings.edit in site module	صلاحية تعديل عنوان ووصف قسم المقالات على اللاندينغ في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
427	View Article Leads	عرض العملاء المحتملين من المقالات	site.article_leads.view	site	Permission to article_leads.view in site module	صلاحية عرض العملاء المحتملين من المقالات في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
428	Delete Article Leads	حذف طلبات العملاء المحتملين	site.article_leads.delete	site	Permission to article_leads.delete in site module	صلاحية حذف طلبات العملاء المحتملين في وحدة site	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
429	View AI ERP Brain	عرض لوحة الذكاء الاصطناعي للنظام	ai_brain.view	ai_brain	Permission to view in ai_brain module	صلاحية عرض لوحة الذكاء الاصطناعي للنظام في وحدة ai_brain	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
430	View Financial Records	عرض السجلات المالية	financial_records.view	financial_records	Permission to view in financial_records module	صلاحية عرض السجلات المالية في وحدة financial_records	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
431	Edit Financial Records	تعديل السجلات المالية	financial_records.edit	financial_records	Permission to edit in financial_records module	صلاحية تعديل السجلات المالية في وحدة financial_records	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
432	Manage workflow materials	إدارة خامات الدراسة	workflow.materials.manage	workflow	Permission to materials.manage in workflow module	صلاحية إدارة خامات الدراسة في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
433	View technical office	عرض المكتب الفني	workflow.materials.view	workflow	Permission to materials.view in workflow module	صلاحية عرض المكتب الفني في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
434	Add requests, shortages and supply orders	إضافة طلب/نقص/أمر توريد	workflow.materials.add	workflow	Permission to materials.add in workflow module	صلاحية إضافة طلب/نقص/أمر توريد في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
435	Export technical office Excel	تصدير Excel	workflow.materials.export	workflow	Permission to materials.export in workflow module	صلاحية تصدير Excel في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
436	Import technical office Excel	استيراد Excel	workflow.materials.import	workflow	Permission to materials.import in workflow module	صلاحية استيراد Excel في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
437	Approve technical study	اعتماد الدراسة الفنية	workflow.materials.complete	workflow	Permission to materials.complete in workflow module	صلاحية اعتماد الدراسة الفنية في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
438	Edit approved technical study	تعديل الدراسة الفنية بعد الاعتماد	workflow.materials.edit_approved	workflow	Permission to materials.edit_approved in workflow module	صلاحية تعديل الدراسة الفنية بعد الاعتماد في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
439	Reassign workflow stage owner	إعادة تعيين مسؤول المرحلة	workflow.reassign	workflow	Permission to reassign in workflow module	صلاحية إعادة تعيين مسؤول المرحلة في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
440	Technical office manager	مدير المكتب الفني	workflow.manager.technical_office	workflow	Permission to manager.technical_office in workflow module	صلاحية مدير المكتب الفني في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
441	Accounts manager	مدير الحسابات	workflow.manager.accounts	workflow	Permission to manager.accounts in workflow module	صلاحية مدير الحسابات في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
442	Client helpers can work on and finish the open stage	المساعد يعمل على مرحلة العميل وينهيها	workflow.helpers.act	workflow	Permission to helpers.act in workflow module	صلاحية المساعد يعمل على مرحلة العميل وينهيها في وحدة workflow	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
\.

COPY public.personal_access_tokens (id, tokenable_type, tokenable_id, name, token, abilities, last_used_at, expires_at, created_at, updated_at) FROM stdin;
\.

COPY public.petty_cashes (id, expense_number, expense_date, description, amount, currency, employee_name, category, receipt_notes, receipt_file, status, created_by, approved_by, approved_at, reimbursed_by, reimbursed_at, rejection_reason, created_at, updated_at, deleted_at, tenant_id, payment_method, bank_account_id, project_id, cost_center_id, exchange_rate) FROM stdin;
\.

COPY public.platform_brands (id, is_default, display_name, display_name_ar, short_name, logo_light, logo_dark, favicon, colors, website_title, website_description, export_prefix, mobile_app_name, domain, created_at, updated_at) FROM stdin;
\.

COPY public.price_quotes (id, tenant_id, quote_number, client_id, client_name, client_email, client_phone, client_address, columns, items, tax_enabled, tax_mode, document_tax_rate, subtotal, tax_amount, total, currency, status, quote_date, expiry_date, description, notes, created_by, import_source, import_legacy_id, created_at, updated_at, deleted_at, offer) FROM stdin;
\.

COPY public.progress_claims (id, tenant_id, direction, number, project_id, contract_id, client_id, supplier_id, claim_date, due_date, status, items, gross, retention_percent, retention_amount, tax_percent, tax_amount, withholding_percent, withholding_amount, advance_deduction, other_deductions, deductions_note, net, retention_released, notes, created_by, approved_by, approved_at, created_at, updated_at, deleted_at) FROM stdin;
\.

COPY public.project_attachments (id, project_id, filename, original_filename, file_path, file_size, mime_type, uploaded_by, created_at, updated_at, tenant_id, disk, design_type) FROM stdin;
\.

COPY public.project_boqs (id, tenant_id, project_id, number, issued_at, admin_pct, vat_pct, discount, total, items, estimated_cost, frozen_by, frozen_at, created_at, updated_at) FROM stdin;
\.

COPY public.project_chat_messages (id, tenant_id, project_id, user_id, type, body, meta, file_path, original_filename, mime_type, file_size, edited_at, created_at, updated_at, deleted_at) FROM stdin;
\.

COPY public.project_chat_participant_states (id, tenant_id, project_id, user_id, last_read_message_id, last_delivered_message_id, created_at, updated_at) FROM stdin;
\.

COPY public.project_design_stages (id, tenant_id, project_id, type, status, assignee_id, due_date, created_at, updated_at) FROM stdin;
\.

COPY public.project_user (id, project_id, user_id, role, created_at, updated_at) FROM stdin;
\.

COPY public.projects (id, code, name, description, client_id, status, progress, hide_progress_from_client, start_date, end_date, budget, currency, project_manager_id, created_by, created_at, updated_at, deleted_at, consumed_budget_amount, tenant_id, renewal_reminder_date, renewal_note, renewal_reminded_at, branch_id, government_entity, city, custom_fields, stage_states, work_type, unit_type, unit_area, site_address) FROM stdin;
\.

COPY public.proposals (id, proposal_number, client_id, client_name, client_email, client_phone, client_address, items, subtotal, tax_rate, tax_amount, total, currency, status, proposal_date, expiry_date, description, notes, created_by, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.push_subscriptions (id, subscribable_type, subscribable_id, endpoint, public_key, auth_token, content_encoding, created_at, updated_at) FROM stdin;
\.

COPY public.qr_codes (id, user_id, title, content, type, status, logo_path, logo_size, size, margin, background_color, foreground_color, qr_image_path, scans_count, last_scanned_at, expires_at, notes, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.reconciliations (id, reconciliation_type, reconciliation_date, entity_type, entity_id, account_id, system_balance, actual_balance, difference, status, reconciled_by, reconciled_at, notes, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.request_approvals (id, approvable_type, approvable_id, approval_level, action, approved_by, notes, rejection_reason, approved_at, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.resource_articles (id, title, slug, content, meta_title, meta_description, keywords, status, published_at, primary_site_service_id, faq_json, created_at, updated_at, cover_image, show_cta_button, cta_button_text, views_count, category, tags, is_free, price, price_currency, price_label) FROM stdin;
\.

COPY public.roadmap_milestones (id, roadmap_id, name, description, target_date, progress, status, "order", created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.roadmap_phases (id, roadmap_id, name, description, target_date, progress, status, "order", created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.roadmap_task_assignees (id, roadmap_task_id, user_id, assigned_by, role, assigned_at, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.roadmap_tasks (id, roadmap_id, phase_id, parent_task_id, task_id, name, description, progress, status, start_date, due_date, priority, "order", created_by, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.roadmaps (id, name, description, project_id, status, progress, start_date, end_date, created_by, created_at, updated_at, deleted_at, type, tenant_id) FROM stdin;
\.

COPY public.role_permission (id, role_id, permission_id, created_at, updated_at) FROM stdin;
10	3	3	2027-01-01 05:54:08	2027-01-01 05:54:08
11	3	4	2027-01-01 05:54:08	2027-01-01 05:54:08
12	3	393	2027-01-01 05:54:08	2027-01-01 05:54:08
13	3	394	2027-01-01 05:54:08	2027-01-01 05:54:08
14	4	3	2027-01-01 05:54:08	2027-01-01 05:54:08
15	4	4	2027-01-01 05:54:08	2027-01-01 05:54:08
16	4	393	2027-01-01 05:54:08	2027-01-01 05:54:08
17	4	394	2027-01-01 05:54:08	2027-01-01 05:54:08
18	4	432	2027-01-01 05:54:08	2027-01-01 05:54:08
19	5	3	2027-01-01 05:54:08	2027-01-01 05:54:08
20	5	98	2027-01-01 05:54:08	2027-01-01 05:54:08
21	5	99	2027-01-01 05:54:08	2027-01-01 05:54:08
22	5	100	2027-01-01 05:54:08	2027-01-01 05:54:08
23	5	101	2027-01-01 05:54:08	2027-01-01 05:54:08
24	5	234	2027-01-01 05:54:08	2027-01-01 05:54:08
25	5	235	2027-01-01 05:54:08	2027-01-01 05:54:08
26	5	236	2027-01-01 05:54:08	2027-01-01 05:54:08
27	5	237	2027-01-01 05:54:08	2027-01-01 05:54:08
28	5	393	2027-01-01 05:54:08	2027-01-01 05:54:08
29	5	394	2027-01-01 05:54:08	2027-01-01 05:54:08
30	4	433	2027-01-01 05:54:08	2027-01-01 05:54:08
31	4	434	2027-01-01 05:54:08	2027-01-01 05:54:08
32	4	435	2027-01-01 05:54:08	2027-01-01 05:54:08
33	4	436	2027-01-01 05:54:08	2027-01-01 05:54:08
34	4	437	2027-01-01 05:54:08	2027-01-01 05:54:08
35	6	3	2027-01-01 05:54:09	2027-01-01 05:54:09
36	6	393	2027-01-01 05:54:09	2027-01-01 05:54:09
37	6	394	2027-01-01 05:54:09	2027-01-01 05:54:09
38	7	3	2027-01-01 05:54:09	2027-01-01 05:54:09
39	7	393	2027-01-01 05:54:09	2027-01-01 05:54:09
40	7	394	2027-01-01 05:54:09	2027-01-01 05:54:09
41	8	3	2027-01-01 05:54:09	2027-01-01 05:54:09
42	8	393	2027-01-01 05:54:09	2027-01-01 05:54:09
43	8	394	2027-01-01 05:54:09	2027-01-01 05:54:09
46	3	8	2027-01-01 05:54:09	2027-01-01 05:54:09
47	4	8	2027-01-01 05:54:09	2027-01-01 05:54:09
48	5	8	2027-01-01 05:54:09	2027-01-01 05:54:09
49	6	8	2027-01-01 05:54:09	2027-01-01 05:54:09
50	7	8	2027-01-01 05:54:09	2027-01-01 05:54:09
51	8	8	2027-01-01 05:54:09	2027-01-01 05:54:09
57	3	194	2027-01-01 05:54:10	2027-01-01 05:54:10
58	4	194	2027-01-01 05:54:10	2027-01-01 05:54:10
59	4	10	2027-01-01 05:54:10	2027-01-01 05:54:10
60	6	194	2027-01-01 05:54:10	2027-01-01 05:54:10
61	7	194	2027-01-01 05:54:10	2027-01-01 05:54:10
62	8	194	2027-01-01 05:54:10	2027-01-01 05:54:10
91	3	20	2027-01-01 05:54:10	2027-01-01 05:54:10
92	3	22	2027-01-01 05:54:10	2027-01-01 05:54:10
93	3	25	2027-01-01 05:54:10	2027-01-01 05:54:10
94	3	27	2027-01-01 05:54:10	2027-01-01 05:54:10
95	3	30	2027-01-01 05:54:10	2027-01-01 05:54:10
96	3	31	2027-01-01 05:54:10	2027-01-01 05:54:10
97	3	32	2027-01-01 05:54:10	2027-01-01 05:54:10
98	3	34	2027-01-01 05:54:10	2027-01-01 05:54:10
99	3	35	2027-01-01 05:54:10	2027-01-01 05:54:10
100	3	36	2027-01-01 05:54:10	2027-01-01 05:54:10
101	3	37	2027-01-01 05:54:10	2027-01-01 05:54:10
102	3	39	2027-01-01 05:54:10	2027-01-01 05:54:10
103	3	40	2027-01-01 05:54:10	2027-01-01 05:54:10
104	3	42	2027-01-01 05:54:10	2027-01-01 05:54:10
105	3	45	2027-01-01 05:54:10	2027-01-01 05:54:10
106	3	47	2027-01-01 05:54:10	2027-01-01 05:54:10
107	3	50	2027-01-01 05:54:10	2027-01-01 05:54:10
108	3	52	2027-01-01 05:54:10	2027-01-01 05:54:10
109	3	55	2027-01-01 05:54:10	2027-01-01 05:54:10
110	3	57	2027-01-01 05:54:10	2027-01-01 05:54:10
111	3	60	2027-01-01 05:54:10	2027-01-01 05:54:10
112	3	62	2027-01-01 05:54:10	2027-01-01 05:54:10
113	3	65	2027-01-01 05:54:10	2027-01-01 05:54:10
114	3	67	2027-01-01 05:54:10	2027-01-01 05:54:10
115	3	70	2027-01-01 05:54:10	2027-01-01 05:54:10
116	3	72	2027-01-01 05:54:10	2027-01-01 05:54:10
117	4	20	2027-01-01 05:54:10	2027-01-01 05:54:10
118	4	22	2027-01-01 05:54:10	2027-01-01 05:54:10
119	4	25	2027-01-01 05:54:10	2027-01-01 05:54:10
120	4	27	2027-01-01 05:54:10	2027-01-01 05:54:10
121	4	30	2027-01-01 05:54:10	2027-01-01 05:54:10
122	4	32	2027-01-01 05:54:10	2027-01-01 05:54:10
123	4	35	2027-01-01 05:54:10	2027-01-01 05:54:10
124	4	37	2027-01-01 05:54:10	2027-01-01 05:54:10
125	4	40	2027-01-01 05:54:10	2027-01-01 05:54:10
126	4	42	2027-01-01 05:54:10	2027-01-01 05:54:10
127	4	45	2027-01-01 05:54:10	2027-01-01 05:54:10
128	4	47	2027-01-01 05:54:10	2027-01-01 05:54:10
129	4	50	2027-01-01 05:54:10	2027-01-01 05:54:10
130	4	52	2027-01-01 05:54:10	2027-01-01 05:54:10
131	4	55	2027-01-01 05:54:10	2027-01-01 05:54:10
132	4	56	2027-01-01 05:54:10	2027-01-01 05:54:10
133	4	57	2027-01-01 05:54:10	2027-01-01 05:54:10
134	4	59	2027-01-01 05:54:10	2027-01-01 05:54:10
135	4	60	2027-01-01 05:54:10	2027-01-01 05:54:10
136	4	61	2027-01-01 05:54:10	2027-01-01 05:54:10
137	4	62	2027-01-01 05:54:10	2027-01-01 05:54:10
138	4	64	2027-01-01 05:54:10	2027-01-01 05:54:10
139	4	65	2027-01-01 05:54:10	2027-01-01 05:54:10
140	4	67	2027-01-01 05:54:10	2027-01-01 05:54:10
141	4	70	2027-01-01 05:54:10	2027-01-01 05:54:10
142	4	72	2027-01-01 05:54:10	2027-01-01 05:54:10
143	5	20	2027-01-01 05:54:10	2027-01-01 05:54:10
144	5	22	2027-01-01 05:54:10	2027-01-01 05:54:10
145	5	25	2027-01-01 05:54:10	2027-01-01 05:54:10
146	5	27	2027-01-01 05:54:10	2027-01-01 05:54:10
147	5	30	2027-01-01 05:54:10	2027-01-01 05:54:10
148	5	32	2027-01-01 05:54:10	2027-01-01 05:54:10
149	5	35	2027-01-01 05:54:10	2027-01-01 05:54:10
150	5	37	2027-01-01 05:54:10	2027-01-01 05:54:10
151	5	40	2027-01-01 05:54:10	2027-01-01 05:54:10
152	5	42	2027-01-01 05:54:10	2027-01-01 05:54:10
153	5	45	2027-01-01 05:54:10	2027-01-01 05:54:10
154	5	46	2027-01-01 05:54:10	2027-01-01 05:54:10
155	5	47	2027-01-01 05:54:10	2027-01-01 05:54:10
156	5	49	2027-01-01 05:54:10	2027-01-01 05:54:10
157	5	50	2027-01-01 05:54:10	2027-01-01 05:54:10
158	5	52	2027-01-01 05:54:10	2027-01-01 05:54:10
159	5	55	2027-01-01 05:54:10	2027-01-01 05:54:10
160	5	57	2027-01-01 05:54:10	2027-01-01 05:54:10
161	5	60	2027-01-01 05:54:10	2027-01-01 05:54:10
162	5	62	2027-01-01 05:54:10	2027-01-01 05:54:10
163	5	65	2027-01-01 05:54:10	2027-01-01 05:54:10
164	5	66	2027-01-01 05:54:10	2027-01-01 05:54:10
165	5	67	2027-01-01 05:54:10	2027-01-01 05:54:10
166	5	69	2027-01-01 05:54:10	2027-01-01 05:54:10
167	5	70	2027-01-01 05:54:10	2027-01-01 05:54:10
168	5	71	2027-01-01 05:54:10	2027-01-01 05:54:10
169	5	72	2027-01-01 05:54:10	2027-01-01 05:54:10
170	5	74	2027-01-01 05:54:10	2027-01-01 05:54:10
171	6	20	2027-01-01 05:54:10	2027-01-01 05:54:10
172	6	22	2027-01-01 05:54:10	2027-01-01 05:54:10
173	6	25	2027-01-01 05:54:10	2027-01-01 05:54:10
174	6	27	2027-01-01 05:54:10	2027-01-01 05:54:10
175	6	30	2027-01-01 05:54:10	2027-01-01 05:54:10
176	6	32	2027-01-01 05:54:10	2027-01-01 05:54:10
177	6	35	2027-01-01 05:54:10	2027-01-01 05:54:10
178	6	37	2027-01-01 05:54:10	2027-01-01 05:54:10
179	6	40	2027-01-01 05:54:10	2027-01-01 05:54:10
180	6	41	2027-01-01 05:54:10	2027-01-01 05:54:10
181	6	42	2027-01-01 05:54:10	2027-01-01 05:54:10
182	6	44	2027-01-01 05:54:10	2027-01-01 05:54:10
183	6	45	2027-01-01 05:54:10	2027-01-01 05:54:10
184	6	47	2027-01-01 05:54:10	2027-01-01 05:54:10
185	6	50	2027-01-01 05:54:10	2027-01-01 05:54:10
186	6	52	2027-01-01 05:54:10	2027-01-01 05:54:10
187	6	55	2027-01-01 05:54:10	2027-01-01 05:54:10
188	6	57	2027-01-01 05:54:10	2027-01-01 05:54:10
189	6	60	2027-01-01 05:54:10	2027-01-01 05:54:10
190	6	62	2027-01-01 05:54:10	2027-01-01 05:54:10
191	6	65	2027-01-01 05:54:10	2027-01-01 05:54:10
192	6	67	2027-01-01 05:54:10	2027-01-01 05:54:10
193	6	70	2027-01-01 05:54:10	2027-01-01 05:54:10
194	6	72	2027-01-01 05:54:10	2027-01-01 05:54:10
195	7	20	2027-01-01 05:54:10	2027-01-01 05:54:10
196	7	22	2027-01-01 05:54:10	2027-01-01 05:54:10
197	7	25	2027-01-01 05:54:10	2027-01-01 05:54:10
198	7	27	2027-01-01 05:54:10	2027-01-01 05:54:10
199	7	30	2027-01-01 05:54:10	2027-01-01 05:54:10
200	7	32	2027-01-01 05:54:10	2027-01-01 05:54:10
201	7	35	2027-01-01 05:54:10	2027-01-01 05:54:10
202	7	37	2027-01-01 05:54:10	2027-01-01 05:54:10
203	7	40	2027-01-01 05:54:10	2027-01-01 05:54:10
204	7	42	2027-01-01 05:54:10	2027-01-01 05:54:10
205	7	45	2027-01-01 05:54:10	2027-01-01 05:54:10
206	7	47	2027-01-01 05:54:10	2027-01-01 05:54:10
207	7	50	2027-01-01 05:54:10	2027-01-01 05:54:10
208	7	51	2027-01-01 05:54:10	2027-01-01 05:54:10
209	7	52	2027-01-01 05:54:10	2027-01-01 05:54:10
210	7	54	2027-01-01 05:54:10	2027-01-01 05:54:10
211	7	55	2027-01-01 05:54:10	2027-01-01 05:54:10
212	7	57	2027-01-01 05:54:10	2027-01-01 05:54:10
213	7	60	2027-01-01 05:54:10	2027-01-01 05:54:10
214	7	62	2027-01-01 05:54:10	2027-01-01 05:54:10
215	7	65	2027-01-01 05:54:10	2027-01-01 05:54:10
216	7	67	2027-01-01 05:54:10	2027-01-01 05:54:10
217	7	70	2027-01-01 05:54:10	2027-01-01 05:54:10
218	7	72	2027-01-01 05:54:10	2027-01-01 05:54:10
219	8	20	2027-01-01 05:54:10	2027-01-01 05:54:10
220	8	22	2027-01-01 05:54:10	2027-01-01 05:54:10
221	8	25	2027-01-01 05:54:10	2027-01-01 05:54:10
222	8	27	2027-01-01 05:54:10	2027-01-01 05:54:10
223	8	30	2027-01-01 05:54:10	2027-01-01 05:54:10
224	8	32	2027-01-01 05:54:10	2027-01-01 05:54:10
225	8	35	2027-01-01 05:54:10	2027-01-01 05:54:10
226	8	36	2027-01-01 05:54:10	2027-01-01 05:54:10
227	8	37	2027-01-01 05:54:10	2027-01-01 05:54:10
228	8	39	2027-01-01 05:54:10	2027-01-01 05:54:10
229	8	40	2027-01-01 05:54:10	2027-01-01 05:54:10
230	8	42	2027-01-01 05:54:10	2027-01-01 05:54:10
231	8	45	2027-01-01 05:54:10	2027-01-01 05:54:10
232	8	47	2027-01-01 05:54:10	2027-01-01 05:54:10
233	8	50	2027-01-01 05:54:10	2027-01-01 05:54:10
234	8	52	2027-01-01 05:54:10	2027-01-01 05:54:10
235	8	55	2027-01-01 05:54:10	2027-01-01 05:54:10
236	8	57	2027-01-01 05:54:10	2027-01-01 05:54:10
237	8	60	2027-01-01 05:54:10	2027-01-01 05:54:10
238	8	62	2027-01-01 05:54:10	2027-01-01 05:54:10
239	8	65	2027-01-01 05:54:10	2027-01-01 05:54:10
240	8	67	2027-01-01 05:54:10	2027-01-01 05:54:10
241	8	70	2027-01-01 05:54:10	2027-01-01 05:54:10
242	8	72	2027-01-01 05:54:10	2027-01-01 05:54:10
245	3	196	2027-01-01 05:54:11	2027-01-01 05:54:11
246	4	196	2027-01-01 05:54:11	2027-01-01 05:54:11
247	5	196	2027-01-01 05:54:11	2027-01-01 05:54:11
248	6	196	2027-01-01 05:54:11	2027-01-01 05:54:11
249	7	196	2027-01-01 05:54:11	2027-01-01 05:54:11
250	8	196	2027-01-01 05:54:11	2027-01-01 05:54:11
251	5	11	2027-01-01 05:54:12	2027-01-01 05:54:12
252	5	12	2027-01-01 05:54:12	2027-01-01 05:54:12
253	7	56	2027-01-01 05:54:12	2027-01-01 05:54:12
254	7	59	2027-01-01 05:54:12	2027-01-01 05:54:12
255	9	1	2027-01-01 05:54:13	2027-01-01 05:54:13
256	9	2	2027-01-01 05:54:13	2027-01-01 05:54:13
257	9	3	2027-01-01 05:54:13	2027-01-01 05:54:13
258	9	4	2027-01-01 05:54:13	2027-01-01 05:54:13
259	9	5	2027-01-01 05:54:13	2027-01-01 05:54:13
260	9	6	2027-01-01 05:54:13	2027-01-01 05:54:13
261	9	7	2027-01-01 05:54:13	2027-01-01 05:54:13
262	9	8	2027-01-01 05:54:13	2027-01-01 05:54:13
263	9	9	2027-01-01 05:54:13	2027-01-01 05:54:13
264	9	10	2027-01-01 05:54:13	2027-01-01 05:54:13
265	9	11	2027-01-01 05:54:13	2027-01-01 05:54:13
266	9	12	2027-01-01 05:54:13	2027-01-01 05:54:13
267	9	13	2027-01-01 05:54:13	2027-01-01 05:54:13
268	9	14	2027-01-01 05:54:13	2027-01-01 05:54:13
269	9	15	2027-01-01 05:54:13	2027-01-01 05:54:13
270	9	16	2027-01-01 05:54:13	2027-01-01 05:54:13
271	9	17	2027-01-01 05:54:13	2027-01-01 05:54:13
272	9	18	2027-01-01 05:54:13	2027-01-01 05:54:13
273	9	19	2027-01-01 05:54:13	2027-01-01 05:54:13
274	9	20	2027-01-01 05:54:13	2027-01-01 05:54:13
275	9	21	2027-01-01 05:54:13	2027-01-01 05:54:13
276	9	22	2027-01-01 05:54:13	2027-01-01 05:54:13
277	9	23	2027-01-01 05:54:13	2027-01-01 05:54:13
278	9	24	2027-01-01 05:54:13	2027-01-01 05:54:13
279	9	25	2027-01-01 05:54:13	2027-01-01 05:54:13
280	9	26	2027-01-01 05:54:13	2027-01-01 05:54:13
281	9	27	2027-01-01 05:54:13	2027-01-01 05:54:13
282	9	28	2027-01-01 05:54:13	2027-01-01 05:54:13
283	9	29	2027-01-01 05:54:13	2027-01-01 05:54:13
284	9	30	2027-01-01 05:54:13	2027-01-01 05:54:13
285	9	31	2027-01-01 05:54:13	2027-01-01 05:54:13
286	9	32	2027-01-01 05:54:13	2027-01-01 05:54:13
287	9	33	2027-01-01 05:54:13	2027-01-01 05:54:13
288	9	34	2027-01-01 05:54:13	2027-01-01 05:54:13
289	9	35	2027-01-01 05:54:13	2027-01-01 05:54:13
290	9	36	2027-01-01 05:54:13	2027-01-01 05:54:13
291	9	37	2027-01-01 05:54:13	2027-01-01 05:54:13
292	9	38	2027-01-01 05:54:13	2027-01-01 05:54:13
293	9	39	2027-01-01 05:54:13	2027-01-01 05:54:13
294	9	40	2027-01-01 05:54:13	2027-01-01 05:54:13
295	9	41	2027-01-01 05:54:13	2027-01-01 05:54:13
296	9	42	2027-01-01 05:54:13	2027-01-01 05:54:13
297	9	43	2027-01-01 05:54:13	2027-01-01 05:54:13
298	9	44	2027-01-01 05:54:13	2027-01-01 05:54:13
299	9	45	2027-01-01 05:54:13	2027-01-01 05:54:13
300	9	46	2027-01-01 05:54:13	2027-01-01 05:54:13
301	9	47	2027-01-01 05:54:13	2027-01-01 05:54:13
302	9	48	2027-01-01 05:54:13	2027-01-01 05:54:13
303	9	49	2027-01-01 05:54:13	2027-01-01 05:54:13
304	9	50	2027-01-01 05:54:13	2027-01-01 05:54:13
305	9	51	2027-01-01 05:54:13	2027-01-01 05:54:13
306	9	52	2027-01-01 05:54:13	2027-01-01 05:54:13
307	9	53	2027-01-01 05:54:13	2027-01-01 05:54:13
308	9	54	2027-01-01 05:54:13	2027-01-01 05:54:13
309	9	55	2027-01-01 05:54:13	2027-01-01 05:54:13
310	9	56	2027-01-01 05:54:13	2027-01-01 05:54:13
311	9	57	2027-01-01 05:54:13	2027-01-01 05:54:13
312	9	58	2027-01-01 05:54:13	2027-01-01 05:54:13
313	9	59	2027-01-01 05:54:13	2027-01-01 05:54:13
314	9	60	2027-01-01 05:54:13	2027-01-01 05:54:13
315	9	61	2027-01-01 05:54:13	2027-01-01 05:54:13
316	9	62	2027-01-01 05:54:13	2027-01-01 05:54:13
317	9	63	2027-01-01 05:54:13	2027-01-01 05:54:13
318	9	64	2027-01-01 05:54:13	2027-01-01 05:54:13
319	9	65	2027-01-01 05:54:13	2027-01-01 05:54:13
320	9	66	2027-01-01 05:54:13	2027-01-01 05:54:13
321	9	67	2027-01-01 05:54:13	2027-01-01 05:54:13
322	9	68	2027-01-01 05:54:13	2027-01-01 05:54:13
323	9	69	2027-01-01 05:54:13	2027-01-01 05:54:13
324	9	70	2027-01-01 05:54:13	2027-01-01 05:54:13
325	9	71	2027-01-01 05:54:13	2027-01-01 05:54:13
326	9	72	2027-01-01 05:54:13	2027-01-01 05:54:13
327	9	73	2027-01-01 05:54:13	2027-01-01 05:54:13
328	9	74	2027-01-01 05:54:13	2027-01-01 05:54:13
329	9	75	2027-01-01 05:54:13	2027-01-01 05:54:13
330	9	76	2027-01-01 05:54:13	2027-01-01 05:54:13
331	9	77	2027-01-01 05:54:13	2027-01-01 05:54:13
332	9	78	2027-01-01 05:54:13	2027-01-01 05:54:13
333	9	79	2027-01-01 05:54:13	2027-01-01 05:54:13
334	9	80	2027-01-01 05:54:13	2027-01-01 05:54:13
335	9	81	2027-01-01 05:54:13	2027-01-01 05:54:13
336	9	82	2027-01-01 05:54:13	2027-01-01 05:54:13
337	9	83	2027-01-01 05:54:13	2027-01-01 05:54:13
338	9	84	2027-01-01 05:54:13	2027-01-01 05:54:13
339	9	85	2027-01-01 05:54:13	2027-01-01 05:54:13
340	9	86	2027-01-01 05:54:13	2027-01-01 05:54:13
341	9	87	2027-01-01 05:54:13	2027-01-01 05:54:13
342	9	88	2027-01-01 05:54:13	2027-01-01 05:54:13
343	9	89	2027-01-01 05:54:13	2027-01-01 05:54:13
344	9	90	2027-01-01 05:54:13	2027-01-01 05:54:13
345	9	91	2027-01-01 05:54:13	2027-01-01 05:54:13
346	9	92	2027-01-01 05:54:13	2027-01-01 05:54:13
347	9	93	2027-01-01 05:54:13	2027-01-01 05:54:13
348	9	94	2027-01-01 05:54:13	2027-01-01 05:54:13
349	9	95	2027-01-01 05:54:13	2027-01-01 05:54:13
350	9	96	2027-01-01 05:54:13	2027-01-01 05:54:13
351	9	97	2027-01-01 05:54:13	2027-01-01 05:54:13
352	9	98	2027-01-01 05:54:13	2027-01-01 05:54:13
353	9	99	2027-01-01 05:54:13	2027-01-01 05:54:13
354	9	100	2027-01-01 05:54:13	2027-01-01 05:54:13
355	9	101	2027-01-01 05:54:13	2027-01-01 05:54:13
356	9	102	2027-01-01 05:54:13	2027-01-01 05:54:13
357	9	103	2027-01-01 05:54:13	2027-01-01 05:54:13
358	9	104	2027-01-01 05:54:13	2027-01-01 05:54:13
359	9	105	2027-01-01 05:54:13	2027-01-01 05:54:13
360	9	106	2027-01-01 05:54:13	2027-01-01 05:54:13
361	9	107	2027-01-01 05:54:13	2027-01-01 05:54:13
362	9	108	2027-01-01 05:54:13	2027-01-01 05:54:13
363	9	109	2027-01-01 05:54:13	2027-01-01 05:54:13
364	9	110	2027-01-01 05:54:13	2027-01-01 05:54:13
365	9	111	2027-01-01 05:54:13	2027-01-01 05:54:13
366	9	112	2027-01-01 05:54:13	2027-01-01 05:54:13
367	9	113	2027-01-01 05:54:13	2027-01-01 05:54:13
368	9	114	2027-01-01 05:54:13	2027-01-01 05:54:13
369	9	115	2027-01-01 05:54:13	2027-01-01 05:54:13
370	9	116	2027-01-01 05:54:13	2027-01-01 05:54:13
371	9	117	2027-01-01 05:54:13	2027-01-01 05:54:13
372	9	118	2027-01-01 05:54:13	2027-01-01 05:54:13
373	9	119	2027-01-01 05:54:13	2027-01-01 05:54:13
374	9	120	2027-01-01 05:54:13	2027-01-01 05:54:13
375	9	121	2027-01-01 05:54:13	2027-01-01 05:54:13
376	9	122	2027-01-01 05:54:13	2027-01-01 05:54:13
377	9	123	2027-01-01 05:54:13	2027-01-01 05:54:13
378	9	124	2027-01-01 05:54:13	2027-01-01 05:54:13
379	9	125	2027-01-01 05:54:13	2027-01-01 05:54:13
380	9	126	2027-01-01 05:54:13	2027-01-01 05:54:13
381	9	127	2027-01-01 05:54:13	2027-01-01 05:54:13
382	9	128	2027-01-01 05:54:13	2027-01-01 05:54:13
383	9	129	2027-01-01 05:54:13	2027-01-01 05:54:13
384	9	130	2027-01-01 05:54:13	2027-01-01 05:54:13
385	9	131	2027-01-01 05:54:13	2027-01-01 05:54:13
386	9	132	2027-01-01 05:54:13	2027-01-01 05:54:13
387	9	133	2027-01-01 05:54:13	2027-01-01 05:54:13
388	9	134	2027-01-01 05:54:13	2027-01-01 05:54:13
389	9	135	2027-01-01 05:54:13	2027-01-01 05:54:13
390	9	136	2027-01-01 05:54:13	2027-01-01 05:54:13
391	9	137	2027-01-01 05:54:13	2027-01-01 05:54:13
392	9	138	2027-01-01 05:54:13	2027-01-01 05:54:13
393	9	139	2027-01-01 05:54:13	2027-01-01 05:54:13
394	9	140	2027-01-01 05:54:13	2027-01-01 05:54:13
395	9	141	2027-01-01 05:54:13	2027-01-01 05:54:13
396	9	142	2027-01-01 05:54:13	2027-01-01 05:54:13
397	9	143	2027-01-01 05:54:13	2027-01-01 05:54:13
398	9	144	2027-01-01 05:54:13	2027-01-01 05:54:13
399	9	145	2027-01-01 05:54:13	2027-01-01 05:54:13
400	9	146	2027-01-01 05:54:13	2027-01-01 05:54:13
401	9	147	2027-01-01 05:54:13	2027-01-01 05:54:13
402	9	148	2027-01-01 05:54:13	2027-01-01 05:54:13
403	9	149	2027-01-01 05:54:13	2027-01-01 05:54:13
404	9	150	2027-01-01 05:54:13	2027-01-01 05:54:13
405	9	151	2027-01-01 05:54:13	2027-01-01 05:54:13
406	9	152	2027-01-01 05:54:13	2027-01-01 05:54:13
407	9	153	2027-01-01 05:54:13	2027-01-01 05:54:13
408	9	154	2027-01-01 05:54:13	2027-01-01 05:54:13
409	9	155	2027-01-01 05:54:13	2027-01-01 05:54:13
410	9	156	2027-01-01 05:54:13	2027-01-01 05:54:13
411	9	157	2027-01-01 05:54:13	2027-01-01 05:54:13
412	9	158	2027-01-01 05:54:13	2027-01-01 05:54:13
413	9	159	2027-01-01 05:54:13	2027-01-01 05:54:13
414	9	160	2027-01-01 05:54:13	2027-01-01 05:54:13
415	9	161	2027-01-01 05:54:13	2027-01-01 05:54:13
416	9	162	2027-01-01 05:54:13	2027-01-01 05:54:13
417	9	163	2027-01-01 05:54:13	2027-01-01 05:54:13
418	9	164	2027-01-01 05:54:13	2027-01-01 05:54:13
419	9	165	2027-01-01 05:54:13	2027-01-01 05:54:13
420	9	166	2027-01-01 05:54:13	2027-01-01 05:54:13
421	9	167	2027-01-01 05:54:13	2027-01-01 05:54:13
422	9	168	2027-01-01 05:54:13	2027-01-01 05:54:13
423	9	169	2027-01-01 05:54:13	2027-01-01 05:54:13
424	9	170	2027-01-01 05:54:13	2027-01-01 05:54:13
425	9	171	2027-01-01 05:54:13	2027-01-01 05:54:13
426	9	172	2027-01-01 05:54:13	2027-01-01 05:54:13
427	9	173	2027-01-01 05:54:13	2027-01-01 05:54:13
428	9	174	2027-01-01 05:54:13	2027-01-01 05:54:13
429	9	175	2027-01-01 05:54:13	2027-01-01 05:54:13
430	9	176	2027-01-01 05:54:13	2027-01-01 05:54:13
431	9	177	2027-01-01 05:54:13	2027-01-01 05:54:13
432	9	178	2027-01-01 05:54:13	2027-01-01 05:54:13
433	9	179	2027-01-01 05:54:13	2027-01-01 05:54:13
434	9	180	2027-01-01 05:54:13	2027-01-01 05:54:13
435	9	181	2027-01-01 05:54:13	2027-01-01 05:54:13
436	9	182	2027-01-01 05:54:13	2027-01-01 05:54:13
437	9	183	2027-01-01 05:54:13	2027-01-01 05:54:13
438	9	184	2027-01-01 05:54:13	2027-01-01 05:54:13
439	9	185	2027-01-01 05:54:13	2027-01-01 05:54:13
440	9	186	2027-01-01 05:54:13	2027-01-01 05:54:13
441	9	187	2027-01-01 05:54:13	2027-01-01 05:54:13
442	9	188	2027-01-01 05:54:13	2027-01-01 05:54:13
443	9	189	2027-01-01 05:54:13	2027-01-01 05:54:13
444	9	190	2027-01-01 05:54:13	2027-01-01 05:54:13
445	9	191	2027-01-01 05:54:13	2027-01-01 05:54:13
446	9	192	2027-01-01 05:54:13	2027-01-01 05:54:13
447	9	193	2027-01-01 05:54:13	2027-01-01 05:54:13
448	9	194	2027-01-01 05:54:13	2027-01-01 05:54:13
449	9	195	2027-01-01 05:54:13	2027-01-01 05:54:13
450	9	196	2027-01-01 05:54:13	2027-01-01 05:54:13
451	9	197	2027-01-01 05:54:13	2027-01-01 05:54:13
452	9	198	2027-01-01 05:54:13	2027-01-01 05:54:13
453	9	199	2027-01-01 05:54:13	2027-01-01 05:54:13
454	9	200	2027-01-01 05:54:13	2027-01-01 05:54:13
455	9	201	2027-01-01 05:54:13	2027-01-01 05:54:13
456	9	202	2027-01-01 05:54:13	2027-01-01 05:54:13
457	9	203	2027-01-01 05:54:13	2027-01-01 05:54:13
458	9	204	2027-01-01 05:54:13	2027-01-01 05:54:13
459	9	205	2027-01-01 05:54:13	2027-01-01 05:54:13
460	9	206	2027-01-01 05:54:13	2027-01-01 05:54:13
461	9	207	2027-01-01 05:54:13	2027-01-01 05:54:13
462	9	208	2027-01-01 05:54:13	2027-01-01 05:54:13
463	9	209	2027-01-01 05:54:13	2027-01-01 05:54:13
464	9	210	2027-01-01 05:54:13	2027-01-01 05:54:13
465	9	211	2027-01-01 05:54:13	2027-01-01 05:54:13
466	9	212	2027-01-01 05:54:13	2027-01-01 05:54:13
467	9	213	2027-01-01 05:54:13	2027-01-01 05:54:13
468	9	214	2027-01-01 05:54:13	2027-01-01 05:54:13
469	9	215	2027-01-01 05:54:13	2027-01-01 05:54:13
470	9	216	2027-01-01 05:54:13	2027-01-01 05:54:13
471	9	217	2027-01-01 05:54:13	2027-01-01 05:54:13
472	9	218	2027-01-01 05:54:13	2027-01-01 05:54:13
473	9	219	2027-01-01 05:54:13	2027-01-01 05:54:13
474	9	220	2027-01-01 05:54:13	2027-01-01 05:54:13
475	9	221	2027-01-01 05:54:13	2027-01-01 05:54:13
476	9	222	2027-01-01 05:54:13	2027-01-01 05:54:13
477	9	223	2027-01-01 05:54:13	2027-01-01 05:54:13
478	9	224	2027-01-01 05:54:13	2027-01-01 05:54:13
479	9	225	2027-01-01 05:54:13	2027-01-01 05:54:13
480	9	226	2027-01-01 05:54:13	2027-01-01 05:54:13
481	9	227	2027-01-01 05:54:13	2027-01-01 05:54:13
482	9	228	2027-01-01 05:54:13	2027-01-01 05:54:13
483	9	229	2027-01-01 05:54:13	2027-01-01 05:54:13
484	9	230	2027-01-01 05:54:13	2027-01-01 05:54:13
485	9	231	2027-01-01 05:54:13	2027-01-01 05:54:13
486	9	232	2027-01-01 05:54:13	2027-01-01 05:54:13
487	9	233	2027-01-01 05:54:13	2027-01-01 05:54:13
488	9	234	2027-01-01 05:54:13	2027-01-01 05:54:13
489	9	235	2027-01-01 05:54:13	2027-01-01 05:54:13
490	9	236	2027-01-01 05:54:13	2027-01-01 05:54:13
491	9	237	2027-01-01 05:54:13	2027-01-01 05:54:13
492	9	238	2027-01-01 05:54:13	2027-01-01 05:54:13
493	9	239	2027-01-01 05:54:13	2027-01-01 05:54:13
494	9	240	2027-01-01 05:54:13	2027-01-01 05:54:13
495	9	241	2027-01-01 05:54:13	2027-01-01 05:54:13
496	9	242	2027-01-01 05:54:13	2027-01-01 05:54:13
497	9	243	2027-01-01 05:54:13	2027-01-01 05:54:13
498	9	244	2027-01-01 05:54:13	2027-01-01 05:54:13
499	9	245	2027-01-01 05:54:13	2027-01-01 05:54:13
500	9	246	2027-01-01 05:54:13	2027-01-01 05:54:13
501	9	247	2027-01-01 05:54:13	2027-01-01 05:54:13
502	9	248	2027-01-01 05:54:13	2027-01-01 05:54:13
503	9	249	2027-01-01 05:54:13	2027-01-01 05:54:13
504	9	250	2027-01-01 05:54:13	2027-01-01 05:54:13
505	9	251	2027-01-01 05:54:13	2027-01-01 05:54:13
506	9	252	2027-01-01 05:54:13	2027-01-01 05:54:13
507	9	253	2027-01-01 05:54:13	2027-01-01 05:54:13
508	9	254	2027-01-01 05:54:13	2027-01-01 05:54:13
509	9	255	2027-01-01 05:54:13	2027-01-01 05:54:13
510	9	256	2027-01-01 05:54:13	2027-01-01 05:54:13
511	9	257	2027-01-01 05:54:13	2027-01-01 05:54:13
512	9	258	2027-01-01 05:54:13	2027-01-01 05:54:13
513	9	259	2027-01-01 05:54:13	2027-01-01 05:54:13
514	9	260	2027-01-01 05:54:13	2027-01-01 05:54:13
515	9	261	2027-01-01 05:54:13	2027-01-01 05:54:13
516	9	262	2027-01-01 05:54:13	2027-01-01 05:54:13
517	9	263	2027-01-01 05:54:13	2027-01-01 05:54:13
518	9	264	2027-01-01 05:54:13	2027-01-01 05:54:13
519	9	265	2027-01-01 05:54:13	2027-01-01 05:54:13
520	9	266	2027-01-01 05:54:13	2027-01-01 05:54:13
521	9	267	2027-01-01 05:54:13	2027-01-01 05:54:13
522	9	268	2027-01-01 05:54:13	2027-01-01 05:54:13
523	9	269	2027-01-01 05:54:13	2027-01-01 05:54:13
524	9	270	2027-01-01 05:54:13	2027-01-01 05:54:13
525	9	271	2027-01-01 05:54:13	2027-01-01 05:54:13
526	9	272	2027-01-01 05:54:13	2027-01-01 05:54:13
527	9	273	2027-01-01 05:54:13	2027-01-01 05:54:13
528	9	274	2027-01-01 05:54:13	2027-01-01 05:54:13
529	9	275	2027-01-01 05:54:13	2027-01-01 05:54:13
530	9	276	2027-01-01 05:54:13	2027-01-01 05:54:13
531	9	277	2027-01-01 05:54:13	2027-01-01 05:54:13
532	9	278	2027-01-01 05:54:13	2027-01-01 05:54:13
533	9	279	2027-01-01 05:54:13	2027-01-01 05:54:13
534	9	280	2027-01-01 05:54:13	2027-01-01 05:54:13
535	9	281	2027-01-01 05:54:13	2027-01-01 05:54:13
536	9	282	2027-01-01 05:54:13	2027-01-01 05:54:13
537	9	283	2027-01-01 05:54:13	2027-01-01 05:54:13
538	9	284	2027-01-01 05:54:13	2027-01-01 05:54:13
539	9	285	2027-01-01 05:54:13	2027-01-01 05:54:13
540	9	286	2027-01-01 05:54:13	2027-01-01 05:54:13
541	9	287	2027-01-01 05:54:13	2027-01-01 05:54:13
542	9	288	2027-01-01 05:54:13	2027-01-01 05:54:13
543	9	289	2027-01-01 05:54:13	2027-01-01 05:54:13
544	9	290	2027-01-01 05:54:13	2027-01-01 05:54:13
545	9	291	2027-01-01 05:54:13	2027-01-01 05:54:13
546	9	292	2027-01-01 05:54:13	2027-01-01 05:54:13
547	9	293	2027-01-01 05:54:13	2027-01-01 05:54:13
548	9	294	2027-01-01 05:54:13	2027-01-01 05:54:13
549	9	295	2027-01-01 05:54:13	2027-01-01 05:54:13
550	9	296	2027-01-01 05:54:13	2027-01-01 05:54:13
551	9	297	2027-01-01 05:54:13	2027-01-01 05:54:13
552	9	298	2027-01-01 05:54:13	2027-01-01 05:54:13
553	9	299	2027-01-01 05:54:13	2027-01-01 05:54:13
554	9	300	2027-01-01 05:54:13	2027-01-01 05:54:13
555	9	301	2027-01-01 05:54:13	2027-01-01 05:54:13
556	9	302	2027-01-01 05:54:13	2027-01-01 05:54:13
557	9	303	2027-01-01 05:54:13	2027-01-01 05:54:13
558	9	304	2027-01-01 05:54:13	2027-01-01 05:54:13
559	9	305	2027-01-01 05:54:13	2027-01-01 05:54:13
560	9	306	2027-01-01 05:54:13	2027-01-01 05:54:13
561	9	307	2027-01-01 05:54:13	2027-01-01 05:54:13
562	9	308	2027-01-01 05:54:13	2027-01-01 05:54:13
563	9	309	2027-01-01 05:54:13	2027-01-01 05:54:13
564	9	310	2027-01-01 05:54:13	2027-01-01 05:54:13
565	9	311	2027-01-01 05:54:13	2027-01-01 05:54:13
566	9	312	2027-01-01 05:54:13	2027-01-01 05:54:13
567	9	313	2027-01-01 05:54:13	2027-01-01 05:54:13
568	9	314	2027-01-01 05:54:13	2027-01-01 05:54:13
569	9	315	2027-01-01 05:54:13	2027-01-01 05:54:13
570	9	316	2027-01-01 05:54:13	2027-01-01 05:54:13
571	9	317	2027-01-01 05:54:13	2027-01-01 05:54:13
572	9	318	2027-01-01 05:54:13	2027-01-01 05:54:13
573	9	319	2027-01-01 05:54:13	2027-01-01 05:54:13
574	9	320	2027-01-01 05:54:13	2027-01-01 05:54:13
575	9	321	2027-01-01 05:54:13	2027-01-01 05:54:13
576	9	322	2027-01-01 05:54:13	2027-01-01 05:54:13
577	9	323	2027-01-01 05:54:13	2027-01-01 05:54:13
578	9	324	2027-01-01 05:54:13	2027-01-01 05:54:13
579	9	325	2027-01-01 05:54:13	2027-01-01 05:54:13
580	9	326	2027-01-01 05:54:13	2027-01-01 05:54:13
581	9	327	2027-01-01 05:54:13	2027-01-01 05:54:13
582	9	328	2027-01-01 05:54:13	2027-01-01 05:54:13
583	9	329	2027-01-01 05:54:13	2027-01-01 05:54:13
584	9	330	2027-01-01 05:54:13	2027-01-01 05:54:13
585	9	331	2027-01-01 05:54:13	2027-01-01 05:54:13
586	9	332	2027-01-01 05:54:13	2027-01-01 05:54:13
587	9	333	2027-01-01 05:54:13	2027-01-01 05:54:13
588	9	334	2027-01-01 05:54:13	2027-01-01 05:54:13
589	9	335	2027-01-01 05:54:13	2027-01-01 05:54:13
590	9	336	2027-01-01 05:54:13	2027-01-01 05:54:13
591	9	337	2027-01-01 05:54:13	2027-01-01 05:54:13
592	9	338	2027-01-01 05:54:13	2027-01-01 05:54:13
593	9	339	2027-01-01 05:54:13	2027-01-01 05:54:13
594	9	340	2027-01-01 05:54:13	2027-01-01 05:54:13
595	9	341	2027-01-01 05:54:13	2027-01-01 05:54:13
596	9	342	2027-01-01 05:54:13	2027-01-01 05:54:13
597	9	343	2027-01-01 05:54:13	2027-01-01 05:54:13
598	9	344	2027-01-01 05:54:13	2027-01-01 05:54:13
599	9	345	2027-01-01 05:54:13	2027-01-01 05:54:13
600	9	346	2027-01-01 05:54:13	2027-01-01 05:54:13
601	9	347	2027-01-01 05:54:13	2027-01-01 05:54:13
602	9	348	2027-01-01 05:54:13	2027-01-01 05:54:13
603	9	349	2027-01-01 05:54:13	2027-01-01 05:54:13
604	9	350	2027-01-01 05:54:13	2027-01-01 05:54:13
605	9	351	2027-01-01 05:54:13	2027-01-01 05:54:13
606	9	352	2027-01-01 05:54:13	2027-01-01 05:54:13
607	9	353	2027-01-01 05:54:13	2027-01-01 05:54:13
608	9	354	2027-01-01 05:54:13	2027-01-01 05:54:13
609	9	355	2027-01-01 05:54:13	2027-01-01 05:54:13
610	9	356	2027-01-01 05:54:13	2027-01-01 05:54:13
611	9	357	2027-01-01 05:54:13	2027-01-01 05:54:13
612	9	358	2027-01-01 05:54:13	2027-01-01 05:54:13
613	9	359	2027-01-01 05:54:13	2027-01-01 05:54:13
614	9	360	2027-01-01 05:54:13	2027-01-01 05:54:13
615	9	361	2027-01-01 05:54:13	2027-01-01 05:54:13
616	9	362	2027-01-01 05:54:13	2027-01-01 05:54:13
617	9	363	2027-01-01 05:54:13	2027-01-01 05:54:13
618	9	364	2027-01-01 05:54:13	2027-01-01 05:54:13
619	9	365	2027-01-01 05:54:13	2027-01-01 05:54:13
620	9	366	2027-01-01 05:54:13	2027-01-01 05:54:13
621	9	367	2027-01-01 05:54:13	2027-01-01 05:54:13
622	9	368	2027-01-01 05:54:13	2027-01-01 05:54:13
623	9	369	2027-01-01 05:54:13	2027-01-01 05:54:13
624	9	370	2027-01-01 05:54:13	2027-01-01 05:54:13
625	9	371	2027-01-01 05:54:13	2027-01-01 05:54:13
626	9	372	2027-01-01 05:54:13	2027-01-01 05:54:13
627	9	373	2027-01-01 05:54:13	2027-01-01 05:54:13
628	9	374	2027-01-01 05:54:13	2027-01-01 05:54:13
629	9	375	2027-01-01 05:54:13	2027-01-01 05:54:13
630	9	376	2027-01-01 05:54:13	2027-01-01 05:54:13
631	9	377	2027-01-01 05:54:13	2027-01-01 05:54:13
632	9	378	2027-01-01 05:54:13	2027-01-01 05:54:13
633	9	379	2027-01-01 05:54:13	2027-01-01 05:54:13
634	9	380	2027-01-01 05:54:13	2027-01-01 05:54:13
635	9	381	2027-01-01 05:54:13	2027-01-01 05:54:13
636	9	382	2027-01-01 05:54:13	2027-01-01 05:54:13
637	9	383	2027-01-01 05:54:13	2027-01-01 05:54:13
638	9	384	2027-01-01 05:54:13	2027-01-01 05:54:13
639	9	385	2027-01-01 05:54:13	2027-01-01 05:54:13
640	9	386	2027-01-01 05:54:13	2027-01-01 05:54:13
641	9	387	2027-01-01 05:54:13	2027-01-01 05:54:13
642	9	388	2027-01-01 05:54:13	2027-01-01 05:54:13
643	9	389	2027-01-01 05:54:13	2027-01-01 05:54:13
644	9	390	2027-01-01 05:54:13	2027-01-01 05:54:13
645	9	391	2027-01-01 05:54:13	2027-01-01 05:54:13
646	9	392	2027-01-01 05:54:13	2027-01-01 05:54:13
647	9	393	2027-01-01 05:54:13	2027-01-01 05:54:13
648	9	394	2027-01-01 05:54:13	2027-01-01 05:54:13
649	9	395	2027-01-01 05:54:13	2027-01-01 05:54:13
650	9	396	2027-01-01 05:54:13	2027-01-01 05:54:13
651	9	397	2027-01-01 05:54:13	2027-01-01 05:54:13
652	9	398	2027-01-01 05:54:13	2027-01-01 05:54:13
653	9	399	2027-01-01 05:54:13	2027-01-01 05:54:13
654	9	400	2027-01-01 05:54:13	2027-01-01 05:54:13
655	9	401	2027-01-01 05:54:13	2027-01-01 05:54:13
656	9	402	2027-01-01 05:54:13	2027-01-01 05:54:13
657	9	403	2027-01-01 05:54:13	2027-01-01 05:54:13
658	9	404	2027-01-01 05:54:13	2027-01-01 05:54:13
659	9	405	2027-01-01 05:54:13	2027-01-01 05:54:13
660	9	406	2027-01-01 05:54:13	2027-01-01 05:54:13
661	9	407	2027-01-01 05:54:13	2027-01-01 05:54:13
662	9	408	2027-01-01 05:54:13	2027-01-01 05:54:13
663	9	409	2027-01-01 05:54:13	2027-01-01 05:54:13
664	9	410	2027-01-01 05:54:13	2027-01-01 05:54:13
665	9	411	2027-01-01 05:54:13	2027-01-01 05:54:13
666	9	412	2027-01-01 05:54:13	2027-01-01 05:54:13
667	9	413	2027-01-01 05:54:13	2027-01-01 05:54:13
668	9	414	2027-01-01 05:54:13	2027-01-01 05:54:13
669	9	415	2027-01-01 05:54:13	2027-01-01 05:54:13
670	9	416	2027-01-01 05:54:13	2027-01-01 05:54:13
671	9	417	2027-01-01 05:54:13	2027-01-01 05:54:13
672	9	418	2027-01-01 05:54:13	2027-01-01 05:54:13
673	9	419	2027-01-01 05:54:13	2027-01-01 05:54:13
674	9	420	2027-01-01 05:54:13	2027-01-01 05:54:13
675	9	421	2027-01-01 05:54:13	2027-01-01 05:54:13
676	9	422	2027-01-01 05:54:13	2027-01-01 05:54:13
677	9	423	2027-01-01 05:54:13	2027-01-01 05:54:13
678	9	424	2027-01-01 05:54:13	2027-01-01 05:54:13
679	9	425	2027-01-01 05:54:13	2027-01-01 05:54:13
680	9	426	2027-01-01 05:54:13	2027-01-01 05:54:13
681	9	427	2027-01-01 05:54:13	2027-01-01 05:54:13
682	9	428	2027-01-01 05:54:13	2027-01-01 05:54:13
683	9	429	2027-01-01 05:54:13	2027-01-01 05:54:13
684	9	430	2027-01-01 05:54:13	2027-01-01 05:54:13
685	9	431	2027-01-01 05:54:13	2027-01-01 05:54:13
686	9	432	2027-01-01 05:54:13	2027-01-01 05:54:13
687	9	433	2027-01-01 05:54:13	2027-01-01 05:54:13
688	9	434	2027-01-01 05:54:13	2027-01-01 05:54:13
689	9	435	2027-01-01 05:54:13	2027-01-01 05:54:13
690	9	436	2027-01-01 05:54:13	2027-01-01 05:54:13
691	9	437	2027-01-01 05:54:13	2027-01-01 05:54:13
692	9	438	2027-01-01 05:54:13	2027-01-01 05:54:13
693	9	439	2027-01-01 05:54:13	2027-01-01 05:54:13
694	9	440	2027-01-01 05:54:13	2027-01-01 05:54:13
695	9	441	2027-01-01 05:54:13	2027-01-01 05:54:13
696	9	442	2027-01-01 05:54:13	2027-01-01 05:54:13
697	10	1	2027-01-01 05:54:13	2027-01-01 05:54:13
698	10	2	2027-01-01 05:54:13	2027-01-01 05:54:13
699	10	3	2027-01-01 05:54:13	2027-01-01 05:54:13
700	10	4	2027-01-01 05:54:13	2027-01-01 05:54:13
701	10	5	2027-01-01 05:54:13	2027-01-01 05:54:13
702	10	6	2027-01-01 05:54:13	2027-01-01 05:54:13
703	10	8	2027-01-01 05:54:13	2027-01-01 05:54:13
704	10	11	2027-01-01 05:54:13	2027-01-01 05:54:13
705	10	12	2027-01-01 05:54:13	2027-01-01 05:54:13
706	10	13	2027-01-01 05:54:13	2027-01-01 05:54:13
707	10	14	2027-01-01 05:54:13	2027-01-01 05:54:13
708	10	15	2027-01-01 05:54:13	2027-01-01 05:54:13
709	10	16	2027-01-01 05:54:13	2027-01-01 05:54:13
710	10	17	2027-01-01 05:54:13	2027-01-01 05:54:13
711	10	18	2027-01-01 05:54:13	2027-01-01 05:54:13
712	10	19	2027-01-01 05:54:13	2027-01-01 05:54:13
713	10	20	2027-01-01 05:54:13	2027-01-01 05:54:13
714	10	21	2027-01-01 05:54:13	2027-01-01 05:54:13
715	10	22	2027-01-01 05:54:13	2027-01-01 05:54:13
716	10	23	2027-01-01 05:54:13	2027-01-01 05:54:13
717	10	24	2027-01-01 05:54:13	2027-01-01 05:54:13
718	10	25	2027-01-01 05:54:13	2027-01-01 05:54:13
719	10	26	2027-01-01 05:54:13	2027-01-01 05:54:13
720	10	27	2027-01-01 05:54:13	2027-01-01 05:54:13
721	10	28	2027-01-01 05:54:13	2027-01-01 05:54:13
722	10	29	2027-01-01 05:54:13	2027-01-01 05:54:13
723	10	30	2027-01-01 05:54:13	2027-01-01 05:54:13
724	10	31	2027-01-01 05:54:13	2027-01-01 05:54:13
725	10	32	2027-01-01 05:54:13	2027-01-01 05:54:13
726	10	33	2027-01-01 05:54:13	2027-01-01 05:54:13
727	10	34	2027-01-01 05:54:13	2027-01-01 05:54:13
728	10	35	2027-01-01 05:54:13	2027-01-01 05:54:13
729	10	36	2027-01-01 05:54:13	2027-01-01 05:54:13
730	10	37	2027-01-01 05:54:13	2027-01-01 05:54:13
731	10	38	2027-01-01 05:54:13	2027-01-01 05:54:13
732	10	39	2027-01-01 05:54:13	2027-01-01 05:54:13
733	10	40	2027-01-01 05:54:13	2027-01-01 05:54:13
734	10	41	2027-01-01 05:54:13	2027-01-01 05:54:13
735	10	42	2027-01-01 05:54:13	2027-01-01 05:54:13
736	10	43	2027-01-01 05:54:13	2027-01-01 05:54:13
737	10	44	2027-01-01 05:54:13	2027-01-01 05:54:13
738	10	45	2027-01-01 05:54:13	2027-01-01 05:54:13
739	10	46	2027-01-01 05:54:13	2027-01-01 05:54:13
740	10	47	2027-01-01 05:54:13	2027-01-01 05:54:13
741	10	48	2027-01-01 05:54:13	2027-01-01 05:54:13
742	10	49	2027-01-01 05:54:13	2027-01-01 05:54:13
743	10	50	2027-01-01 05:54:13	2027-01-01 05:54:13
744	10	51	2027-01-01 05:54:13	2027-01-01 05:54:13
745	10	52	2027-01-01 05:54:13	2027-01-01 05:54:13
746	10	53	2027-01-01 05:54:13	2027-01-01 05:54:13
747	10	54	2027-01-01 05:54:13	2027-01-01 05:54:13
748	10	55	2027-01-01 05:54:13	2027-01-01 05:54:13
749	10	56	2027-01-01 05:54:13	2027-01-01 05:54:13
750	10	57	2027-01-01 05:54:13	2027-01-01 05:54:13
751	10	58	2027-01-01 05:54:13	2027-01-01 05:54:13
752	10	59	2027-01-01 05:54:13	2027-01-01 05:54:13
753	10	60	2027-01-01 05:54:13	2027-01-01 05:54:13
754	10	61	2027-01-01 05:54:13	2027-01-01 05:54:13
755	10	62	2027-01-01 05:54:13	2027-01-01 05:54:13
756	10	63	2027-01-01 05:54:13	2027-01-01 05:54:13
757	10	64	2027-01-01 05:54:13	2027-01-01 05:54:13
758	10	65	2027-01-01 05:54:13	2027-01-01 05:54:13
759	10	66	2027-01-01 05:54:13	2027-01-01 05:54:13
760	10	67	2027-01-01 05:54:13	2027-01-01 05:54:13
761	10	68	2027-01-01 05:54:13	2027-01-01 05:54:13
762	10	69	2027-01-01 05:54:13	2027-01-01 05:54:13
763	10	70	2027-01-01 05:54:13	2027-01-01 05:54:13
764	10	71	2027-01-01 05:54:13	2027-01-01 05:54:13
765	10	72	2027-01-01 05:54:13	2027-01-01 05:54:13
766	10	73	2027-01-01 05:54:13	2027-01-01 05:54:13
767	10	74	2027-01-01 05:54:13	2027-01-01 05:54:13
768	10	75	2027-01-01 05:54:13	2027-01-01 05:54:13
769	10	76	2027-01-01 05:54:13	2027-01-01 05:54:13
770	10	77	2027-01-01 05:54:13	2027-01-01 05:54:13
771	10	78	2027-01-01 05:54:13	2027-01-01 05:54:13
772	10	79	2027-01-01 05:54:13	2027-01-01 05:54:13
773	10	80	2027-01-01 05:54:13	2027-01-01 05:54:13
774	10	81	2027-01-01 05:54:13	2027-01-01 05:54:13
775	10	82	2027-01-01 05:54:13	2027-01-01 05:54:13
776	10	83	2027-01-01 05:54:13	2027-01-01 05:54:13
777	10	84	2027-01-01 05:54:13	2027-01-01 05:54:13
778	10	85	2027-01-01 05:54:13	2027-01-01 05:54:13
779	10	86	2027-01-01 05:54:13	2027-01-01 05:54:13
780	10	87	2027-01-01 05:54:13	2027-01-01 05:54:13
781	10	88	2027-01-01 05:54:13	2027-01-01 05:54:13
782	10	89	2027-01-01 05:54:13	2027-01-01 05:54:13
783	10	90	2027-01-01 05:54:13	2027-01-01 05:54:13
784	10	91	2027-01-01 05:54:13	2027-01-01 05:54:13
785	10	92	2027-01-01 05:54:13	2027-01-01 05:54:13
786	10	93	2027-01-01 05:54:13	2027-01-01 05:54:13
787	10	94	2027-01-01 05:54:13	2027-01-01 05:54:13
788	10	95	2027-01-01 05:54:13	2027-01-01 05:54:13
789	10	96	2027-01-01 05:54:13	2027-01-01 05:54:13
790	10	97	2027-01-01 05:54:13	2027-01-01 05:54:13
791	10	98	2027-01-01 05:54:13	2027-01-01 05:54:13
792	10	99	2027-01-01 05:54:13	2027-01-01 05:54:13
793	10	100	2027-01-01 05:54:13	2027-01-01 05:54:13
794	10	101	2027-01-01 05:54:13	2027-01-01 05:54:13
795	10	102	2027-01-01 05:54:13	2027-01-01 05:54:13
796	10	103	2027-01-01 05:54:13	2027-01-01 05:54:13
797	10	104	2027-01-01 05:54:13	2027-01-01 05:54:13
798	10	105	2027-01-01 05:54:13	2027-01-01 05:54:13
799	10	106	2027-01-01 05:54:13	2027-01-01 05:54:13
800	10	107	2027-01-01 05:54:13	2027-01-01 05:54:13
801	10	108	2027-01-01 05:54:13	2027-01-01 05:54:13
802	10	109	2027-01-01 05:54:13	2027-01-01 05:54:13
803	10	110	2027-01-01 05:54:13	2027-01-01 05:54:13
804	10	111	2027-01-01 05:54:13	2027-01-01 05:54:13
805	10	112	2027-01-01 05:54:13	2027-01-01 05:54:13
806	10	113	2027-01-01 05:54:13	2027-01-01 05:54:13
807	10	114	2027-01-01 05:54:13	2027-01-01 05:54:13
808	10	115	2027-01-01 05:54:13	2027-01-01 05:54:13
809	10	116	2027-01-01 05:54:13	2027-01-01 05:54:13
810	10	117	2027-01-01 05:54:13	2027-01-01 05:54:13
811	10	118	2027-01-01 05:54:13	2027-01-01 05:54:13
812	10	119	2027-01-01 05:54:13	2027-01-01 05:54:13
813	10	120	2027-01-01 05:54:13	2027-01-01 05:54:13
814	10	121	2027-01-01 05:54:13	2027-01-01 05:54:13
815	10	122	2027-01-01 05:54:13	2027-01-01 05:54:13
816	10	123	2027-01-01 05:54:13	2027-01-01 05:54:13
817	10	124	2027-01-01 05:54:13	2027-01-01 05:54:13
818	10	125	2027-01-01 05:54:13	2027-01-01 05:54:13
819	10	126	2027-01-01 05:54:13	2027-01-01 05:54:13
820	10	127	2027-01-01 05:54:13	2027-01-01 05:54:13
821	10	128	2027-01-01 05:54:13	2027-01-01 05:54:13
822	10	129	2027-01-01 05:54:13	2027-01-01 05:54:13
823	10	130	2027-01-01 05:54:13	2027-01-01 05:54:13
824	10	131	2027-01-01 05:54:13	2027-01-01 05:54:13
825	10	132	2027-01-01 05:54:13	2027-01-01 05:54:13
826	10	133	2027-01-01 05:54:13	2027-01-01 05:54:13
827	10	134	2027-01-01 05:54:13	2027-01-01 05:54:13
828	10	135	2027-01-01 05:54:13	2027-01-01 05:54:13
829	10	136	2027-01-01 05:54:13	2027-01-01 05:54:13
830	10	138	2027-01-01 05:54:13	2027-01-01 05:54:13
831	10	139	2027-01-01 05:54:13	2027-01-01 05:54:13
832	10	140	2027-01-01 05:54:13	2027-01-01 05:54:13
833	10	141	2027-01-01 05:54:13	2027-01-01 05:54:13
834	10	142	2027-01-01 05:54:13	2027-01-01 05:54:13
835	10	143	2027-01-01 05:54:13	2027-01-01 05:54:13
836	10	144	2027-01-01 05:54:13	2027-01-01 05:54:13
837	10	145	2027-01-01 05:54:13	2027-01-01 05:54:13
838	10	146	2027-01-01 05:54:13	2027-01-01 05:54:13
839	10	147	2027-01-01 05:54:13	2027-01-01 05:54:13
840	10	148	2027-01-01 05:54:13	2027-01-01 05:54:13
841	10	149	2027-01-01 05:54:13	2027-01-01 05:54:13
842	10	150	2027-01-01 05:54:13	2027-01-01 05:54:13
843	10	151	2027-01-01 05:54:13	2027-01-01 05:54:13
844	10	152	2027-01-01 05:54:13	2027-01-01 05:54:13
845	10	153	2027-01-01 05:54:13	2027-01-01 05:54:13
846	10	154	2027-01-01 05:54:13	2027-01-01 05:54:13
847	10	155	2027-01-01 05:54:13	2027-01-01 05:54:13
848	10	156	2027-01-01 05:54:13	2027-01-01 05:54:13
849	10	157	2027-01-01 05:54:13	2027-01-01 05:54:13
850	10	158	2027-01-01 05:54:13	2027-01-01 05:54:13
851	10	159	2027-01-01 05:54:13	2027-01-01 05:54:13
852	10	160	2027-01-01 05:54:13	2027-01-01 05:54:13
853	10	161	2027-01-01 05:54:13	2027-01-01 05:54:13
854	10	162	2027-01-01 05:54:13	2027-01-01 05:54:13
855	10	163	2027-01-01 05:54:13	2027-01-01 05:54:13
856	10	164	2027-01-01 05:54:13	2027-01-01 05:54:13
857	10	165	2027-01-01 05:54:13	2027-01-01 05:54:13
858	10	166	2027-01-01 05:54:13	2027-01-01 05:54:13
859	10	167	2027-01-01 05:54:13	2027-01-01 05:54:13
860	10	168	2027-01-01 05:54:13	2027-01-01 05:54:13
861	10	169	2027-01-01 05:54:13	2027-01-01 05:54:13
862	10	170	2027-01-01 05:54:13	2027-01-01 05:54:13
863	10	171	2027-01-01 05:54:13	2027-01-01 05:54:13
864	10	172	2027-01-01 05:54:13	2027-01-01 05:54:13
865	10	173	2027-01-01 05:54:13	2027-01-01 05:54:13
866	10	174	2027-01-01 05:54:13	2027-01-01 05:54:13
867	10	175	2027-01-01 05:54:13	2027-01-01 05:54:13
868	10	176	2027-01-01 05:54:13	2027-01-01 05:54:13
869	10	177	2027-01-01 05:54:13	2027-01-01 05:54:13
870	10	178	2027-01-01 05:54:13	2027-01-01 05:54:13
871	10	179	2027-01-01 05:54:13	2027-01-01 05:54:13
872	10	180	2027-01-01 05:54:13	2027-01-01 05:54:13
873	10	181	2027-01-01 05:54:13	2027-01-01 05:54:13
874	10	182	2027-01-01 05:54:13	2027-01-01 05:54:13
875	10	183	2027-01-01 05:54:13	2027-01-01 05:54:13
876	10	184	2027-01-01 05:54:13	2027-01-01 05:54:13
877	10	185	2027-01-01 05:54:13	2027-01-01 05:54:13
878	10	186	2027-01-01 05:54:13	2027-01-01 05:54:13
879	10	187	2027-01-01 05:54:13	2027-01-01 05:54:13
880	10	188	2027-01-01 05:54:13	2027-01-01 05:54:13
881	10	189	2027-01-01 05:54:13	2027-01-01 05:54:13
882	10	190	2027-01-01 05:54:13	2027-01-01 05:54:13
883	10	191	2027-01-01 05:54:13	2027-01-01 05:54:13
884	10	192	2027-01-01 05:54:13	2027-01-01 05:54:13
885	10	193	2027-01-01 05:54:13	2027-01-01 05:54:13
886	10	195	2027-01-01 05:54:13	2027-01-01 05:54:13
887	10	196	2027-01-01 05:54:13	2027-01-01 05:54:13
888	10	197	2027-01-01 05:54:13	2027-01-01 05:54:13
889	10	198	2027-01-01 05:54:13	2027-01-01 05:54:13
890	10	199	2027-01-01 05:54:13	2027-01-01 05:54:13
891	10	200	2027-01-01 05:54:13	2027-01-01 05:54:13
892	10	201	2027-01-01 05:54:13	2027-01-01 05:54:13
893	10	202	2027-01-01 05:54:13	2027-01-01 05:54:13
894	10	203	2027-01-01 05:54:13	2027-01-01 05:54:13
895	10	204	2027-01-01 05:54:13	2027-01-01 05:54:13
896	10	205	2027-01-01 05:54:13	2027-01-01 05:54:13
897	10	206	2027-01-01 05:54:13	2027-01-01 05:54:13
898	10	207	2027-01-01 05:54:13	2027-01-01 05:54:13
899	10	208	2027-01-01 05:54:13	2027-01-01 05:54:13
900	10	209	2027-01-01 05:54:13	2027-01-01 05:54:13
901	10	210	2027-01-01 05:54:13	2027-01-01 05:54:13
902	10	211	2027-01-01 05:54:13	2027-01-01 05:54:13
903	10	212	2027-01-01 05:54:13	2027-01-01 05:54:13
904	10	213	2027-01-01 05:54:13	2027-01-01 05:54:13
905	10	214	2027-01-01 05:54:13	2027-01-01 05:54:13
906	10	215	2027-01-01 05:54:13	2027-01-01 05:54:13
907	10	216	2027-01-01 05:54:13	2027-01-01 05:54:13
908	10	217	2027-01-01 05:54:13	2027-01-01 05:54:13
909	10	218	2027-01-01 05:54:13	2027-01-01 05:54:13
910	10	219	2027-01-01 05:54:13	2027-01-01 05:54:13
911	10	220	2027-01-01 05:54:13	2027-01-01 05:54:13
912	10	221	2027-01-01 05:54:13	2027-01-01 05:54:13
913	10	222	2027-01-01 05:54:13	2027-01-01 05:54:13
914	10	223	2027-01-01 05:54:13	2027-01-01 05:54:13
915	10	224	2027-01-01 05:54:13	2027-01-01 05:54:13
916	10	225	2027-01-01 05:54:13	2027-01-01 05:54:13
917	10	226	2027-01-01 05:54:13	2027-01-01 05:54:13
918	10	227	2027-01-01 05:54:13	2027-01-01 05:54:13
919	10	228	2027-01-01 05:54:13	2027-01-01 05:54:13
920	10	229	2027-01-01 05:54:13	2027-01-01 05:54:13
921	10	230	2027-01-01 05:54:13	2027-01-01 05:54:13
922	10	231	2027-01-01 05:54:13	2027-01-01 05:54:13
923	10	232	2027-01-01 05:54:13	2027-01-01 05:54:13
924	10	233	2027-01-01 05:54:13	2027-01-01 05:54:13
925	10	234	2027-01-01 05:54:13	2027-01-01 05:54:13
926	10	235	2027-01-01 05:54:13	2027-01-01 05:54:13
927	10	236	2027-01-01 05:54:13	2027-01-01 05:54:13
928	10	237	2027-01-01 05:54:13	2027-01-01 05:54:13
929	10	238	2027-01-01 05:54:13	2027-01-01 05:54:13
930	10	239	2027-01-01 05:54:13	2027-01-01 05:54:13
931	10	240	2027-01-01 05:54:13	2027-01-01 05:54:13
932	10	241	2027-01-01 05:54:13	2027-01-01 05:54:13
933	10	242	2027-01-01 05:54:13	2027-01-01 05:54:13
934	10	243	2027-01-01 05:54:13	2027-01-01 05:54:13
935	10	244	2027-01-01 05:54:13	2027-01-01 05:54:13
936	10	245	2027-01-01 05:54:13	2027-01-01 05:54:13
937	10	246	2027-01-01 05:54:13	2027-01-01 05:54:13
938	10	247	2027-01-01 05:54:13	2027-01-01 05:54:13
939	10	248	2027-01-01 05:54:13	2027-01-01 05:54:13
940	10	249	2027-01-01 05:54:13	2027-01-01 05:54:13
941	10	250	2027-01-01 05:54:13	2027-01-01 05:54:13
942	10	251	2027-01-01 05:54:13	2027-01-01 05:54:13
943	10	252	2027-01-01 05:54:13	2027-01-01 05:54:13
944	10	253	2027-01-01 05:54:13	2027-01-01 05:54:13
945	10	254	2027-01-01 05:54:13	2027-01-01 05:54:13
946	10	255	2027-01-01 05:54:13	2027-01-01 05:54:13
947	10	256	2027-01-01 05:54:13	2027-01-01 05:54:13
948	10	257	2027-01-01 05:54:13	2027-01-01 05:54:13
949	10	258	2027-01-01 05:54:13	2027-01-01 05:54:13
950	10	259	2027-01-01 05:54:13	2027-01-01 05:54:13
951	10	260	2027-01-01 05:54:13	2027-01-01 05:54:13
952	10	261	2027-01-01 05:54:13	2027-01-01 05:54:13
953	10	262	2027-01-01 05:54:13	2027-01-01 05:54:13
954	10	263	2027-01-01 05:54:13	2027-01-01 05:54:13
955	10	264	2027-01-01 05:54:13	2027-01-01 05:54:13
956	10	265	2027-01-01 05:54:13	2027-01-01 05:54:13
957	10	266	2027-01-01 05:54:13	2027-01-01 05:54:13
958	10	267	2027-01-01 05:54:13	2027-01-01 05:54:13
959	10	268	2027-01-01 05:54:13	2027-01-01 05:54:13
960	10	269	2027-01-01 05:54:13	2027-01-01 05:54:13
961	10	270	2027-01-01 05:54:13	2027-01-01 05:54:13
962	10	271	2027-01-01 05:54:13	2027-01-01 05:54:13
963	10	272	2027-01-01 05:54:13	2027-01-01 05:54:13
964	10	273	2027-01-01 05:54:13	2027-01-01 05:54:13
965	10	274	2027-01-01 05:54:13	2027-01-01 05:54:13
966	10	275	2027-01-01 05:54:13	2027-01-01 05:54:13
967	10	276	2027-01-01 05:54:13	2027-01-01 05:54:13
968	10	277	2027-01-01 05:54:13	2027-01-01 05:54:13
969	10	278	2027-01-01 05:54:13	2027-01-01 05:54:13
970	10	279	2027-01-01 05:54:13	2027-01-01 05:54:13
971	10	280	2027-01-01 05:54:13	2027-01-01 05:54:13
972	10	281	2027-01-01 05:54:13	2027-01-01 05:54:13
973	10	282	2027-01-01 05:54:13	2027-01-01 05:54:13
974	10	283	2027-01-01 05:54:13	2027-01-01 05:54:13
975	10	284	2027-01-01 05:54:13	2027-01-01 05:54:13
976	10	285	2027-01-01 05:54:13	2027-01-01 05:54:13
977	10	286	2027-01-01 05:54:13	2027-01-01 05:54:13
978	10	287	2027-01-01 05:54:13	2027-01-01 05:54:13
979	10	288	2027-01-01 05:54:13	2027-01-01 05:54:13
980	10	289	2027-01-01 05:54:13	2027-01-01 05:54:13
981	10	290	2027-01-01 05:54:13	2027-01-01 05:54:13
982	10	291	2027-01-01 05:54:13	2027-01-01 05:54:13
983	10	292	2027-01-01 05:54:13	2027-01-01 05:54:13
984	10	293	2027-01-01 05:54:13	2027-01-01 05:54:13
985	10	294	2027-01-01 05:54:13	2027-01-01 05:54:13
986	10	295	2027-01-01 05:54:13	2027-01-01 05:54:13
987	10	296	2027-01-01 05:54:13	2027-01-01 05:54:13
988	10	297	2027-01-01 05:54:13	2027-01-01 05:54:13
989	10	299	2027-01-01 05:54:13	2027-01-01 05:54:13
990	10	300	2027-01-01 05:54:13	2027-01-01 05:54:13
991	10	301	2027-01-01 05:54:13	2027-01-01 05:54:13
992	10	302	2027-01-01 05:54:13	2027-01-01 05:54:13
993	10	303	2027-01-01 05:54:13	2027-01-01 05:54:13
994	10	304	2027-01-01 05:54:13	2027-01-01 05:54:13
995	10	305	2027-01-01 05:54:13	2027-01-01 05:54:13
996	10	306	2027-01-01 05:54:13	2027-01-01 05:54:13
997	10	307	2027-01-01 05:54:13	2027-01-01 05:54:13
998	10	308	2027-01-01 05:54:13	2027-01-01 05:54:13
999	10	309	2027-01-01 05:54:13	2027-01-01 05:54:13
1000	10	310	2027-01-01 05:54:13	2027-01-01 05:54:13
1001	10	311	2027-01-01 05:54:13	2027-01-01 05:54:13
1002	10	312	2027-01-01 05:54:13	2027-01-01 05:54:13
1003	10	313	2027-01-01 05:54:13	2027-01-01 05:54:13
1004	10	314	2027-01-01 05:54:13	2027-01-01 05:54:13
1005	10	315	2027-01-01 05:54:13	2027-01-01 05:54:13
1006	10	316	2027-01-01 05:54:13	2027-01-01 05:54:13
1007	10	317	2027-01-01 05:54:13	2027-01-01 05:54:13
1008	10	318	2027-01-01 05:54:13	2027-01-01 05:54:13
1009	10	319	2027-01-01 05:54:13	2027-01-01 05:54:13
1010	10	320	2027-01-01 05:54:13	2027-01-01 05:54:13
1011	10	321	2027-01-01 05:54:13	2027-01-01 05:54:13
1012	10	322	2027-01-01 05:54:13	2027-01-01 05:54:13
1013	10	323	2027-01-01 05:54:13	2027-01-01 05:54:13
1014	10	324	2027-01-01 05:54:13	2027-01-01 05:54:13
1015	10	325	2027-01-01 05:54:13	2027-01-01 05:54:13
1016	10	326	2027-01-01 05:54:13	2027-01-01 05:54:13
1017	10	327	2027-01-01 05:54:13	2027-01-01 05:54:13
1018	10	328	2027-01-01 05:54:13	2027-01-01 05:54:13
1019	10	329	2027-01-01 05:54:13	2027-01-01 05:54:13
1020	10	330	2027-01-01 05:54:13	2027-01-01 05:54:13
1021	10	331	2027-01-01 05:54:13	2027-01-01 05:54:13
1022	10	332	2027-01-01 05:54:13	2027-01-01 05:54:13
1023	10	333	2027-01-01 05:54:13	2027-01-01 05:54:13
1024	10	334	2027-01-01 05:54:13	2027-01-01 05:54:13
1025	10	335	2027-01-01 05:54:13	2027-01-01 05:54:13
1026	10	336	2027-01-01 05:54:13	2027-01-01 05:54:13
1027	10	337	2027-01-01 05:54:13	2027-01-01 05:54:13
1028	10	338	2027-01-01 05:54:13	2027-01-01 05:54:13
1029	10	339	2027-01-01 05:54:13	2027-01-01 05:54:13
1030	10	340	2027-01-01 05:54:13	2027-01-01 05:54:13
1031	10	341	2027-01-01 05:54:13	2027-01-01 05:54:13
1032	10	342	2027-01-01 05:54:13	2027-01-01 05:54:13
1033	10	343	2027-01-01 05:54:13	2027-01-01 05:54:13
1034	10	344	2027-01-01 05:54:13	2027-01-01 05:54:13
1035	10	345	2027-01-01 05:54:13	2027-01-01 05:54:13
1036	10	346	2027-01-01 05:54:13	2027-01-01 05:54:13
1037	10	347	2027-01-01 05:54:13	2027-01-01 05:54:13
1038	10	348	2027-01-01 05:54:13	2027-01-01 05:54:13
1039	10	349	2027-01-01 05:54:13	2027-01-01 05:54:13
1040	10	350	2027-01-01 05:54:13	2027-01-01 05:54:13
1041	10	351	2027-01-01 05:54:13	2027-01-01 05:54:13
1042	10	352	2027-01-01 05:54:13	2027-01-01 05:54:13
1043	10	353	2027-01-01 05:54:13	2027-01-01 05:54:13
1044	10	354	2027-01-01 05:54:13	2027-01-01 05:54:13
1045	10	355	2027-01-01 05:54:13	2027-01-01 05:54:13
1046	10	356	2027-01-01 05:54:13	2027-01-01 05:54:13
1047	10	357	2027-01-01 05:54:13	2027-01-01 05:54:13
1048	10	358	2027-01-01 05:54:13	2027-01-01 05:54:13
1049	10	359	2027-01-01 05:54:13	2027-01-01 05:54:13
1050	10	360	2027-01-01 05:54:13	2027-01-01 05:54:13
1051	10	361	2027-01-01 05:54:13	2027-01-01 05:54:13
1052	10	362	2027-01-01 05:54:13	2027-01-01 05:54:13
1053	10	363	2027-01-01 05:54:13	2027-01-01 05:54:13
1054	10	364	2027-01-01 05:54:13	2027-01-01 05:54:13
1055	10	365	2027-01-01 05:54:13	2027-01-01 05:54:13
1056	10	366	2027-01-01 05:54:13	2027-01-01 05:54:13
1057	10	367	2027-01-01 05:54:13	2027-01-01 05:54:13
1058	10	368	2027-01-01 05:54:13	2027-01-01 05:54:13
1059	10	369	2027-01-01 05:54:13	2027-01-01 05:54:13
1060	10	370	2027-01-01 05:54:13	2027-01-01 05:54:13
1061	10	371	2027-01-01 05:54:13	2027-01-01 05:54:13
1062	10	372	2027-01-01 05:54:13	2027-01-01 05:54:13
1063	10	373	2027-01-01 05:54:13	2027-01-01 05:54:13
1064	10	374	2027-01-01 05:54:13	2027-01-01 05:54:13
1065	10	375	2027-01-01 05:54:13	2027-01-01 05:54:13
1066	10	376	2027-01-01 05:54:13	2027-01-01 05:54:13
1067	10	377	2027-01-01 05:54:13	2027-01-01 05:54:13
1068	10	378	2027-01-01 05:54:13	2027-01-01 05:54:13
1069	10	381	2027-01-01 05:54:13	2027-01-01 05:54:13
1070	10	383	2027-01-01 05:54:13	2027-01-01 05:54:13
1071	10	384	2027-01-01 05:54:13	2027-01-01 05:54:13
1072	10	385	2027-01-01 05:54:13	2027-01-01 05:54:13
1073	10	386	2027-01-01 05:54:13	2027-01-01 05:54:13
1074	10	387	2027-01-01 05:54:13	2027-01-01 05:54:13
1075	10	388	2027-01-01 05:54:13	2027-01-01 05:54:13
1076	10	389	2027-01-01 05:54:13	2027-01-01 05:54:13
1077	10	390	2027-01-01 05:54:13	2027-01-01 05:54:13
1078	10	391	2027-01-01 05:54:13	2027-01-01 05:54:13
1079	10	392	2027-01-01 05:54:13	2027-01-01 05:54:13
1080	10	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1081	10	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1082	10	395	2027-01-01 05:54:13	2027-01-01 05:54:13
1083	10	396	2027-01-01 05:54:13	2027-01-01 05:54:13
1084	10	397	2027-01-01 05:54:13	2027-01-01 05:54:13
1085	10	398	2027-01-01 05:54:13	2027-01-01 05:54:13
1086	10	399	2027-01-01 05:54:13	2027-01-01 05:54:13
1087	10	406	2027-01-01 05:54:13	2027-01-01 05:54:13
1088	10	407	2027-01-01 05:54:13	2027-01-01 05:54:13
1089	10	408	2027-01-01 05:54:13	2027-01-01 05:54:13
1090	10	409	2027-01-01 05:54:13	2027-01-01 05:54:13
1091	10	410	2027-01-01 05:54:13	2027-01-01 05:54:13
1092	10	411	2027-01-01 05:54:13	2027-01-01 05:54:13
1093	10	412	2027-01-01 05:54:13	2027-01-01 05:54:13
1094	10	413	2027-01-01 05:54:13	2027-01-01 05:54:13
1095	10	414	2027-01-01 05:54:13	2027-01-01 05:54:13
1096	10	415	2027-01-01 05:54:13	2027-01-01 05:54:13
1097	10	416	2027-01-01 05:54:13	2027-01-01 05:54:13
1098	10	417	2027-01-01 05:54:13	2027-01-01 05:54:13
1099	10	418	2027-01-01 05:54:13	2027-01-01 05:54:13
1100	10	419	2027-01-01 05:54:13	2027-01-01 05:54:13
1101	10	420	2027-01-01 05:54:13	2027-01-01 05:54:13
1102	10	421	2027-01-01 05:54:13	2027-01-01 05:54:13
1103	10	422	2027-01-01 05:54:13	2027-01-01 05:54:13
1104	10	423	2027-01-01 05:54:13	2027-01-01 05:54:13
1105	10	424	2027-01-01 05:54:13	2027-01-01 05:54:13
1106	10	425	2027-01-01 05:54:13	2027-01-01 05:54:13
1107	10	426	2027-01-01 05:54:13	2027-01-01 05:54:13
1108	10	427	2027-01-01 05:54:13	2027-01-01 05:54:13
1109	10	428	2027-01-01 05:54:13	2027-01-01 05:54:13
1110	10	429	2027-01-01 05:54:13	2027-01-01 05:54:13
1111	10	430	2027-01-01 05:54:13	2027-01-01 05:54:13
1112	10	431	2027-01-01 05:54:13	2027-01-01 05:54:13
1113	10	432	2027-01-01 05:54:13	2027-01-01 05:54:13
1114	10	433	2027-01-01 05:54:13	2027-01-01 05:54:13
1115	10	434	2027-01-01 05:54:13	2027-01-01 05:54:13
1116	10	435	2027-01-01 05:54:13	2027-01-01 05:54:13
1117	10	436	2027-01-01 05:54:13	2027-01-01 05:54:13
1118	10	437	2027-01-01 05:54:13	2027-01-01 05:54:13
1119	10	438	2027-01-01 05:54:13	2027-01-01 05:54:13
1120	10	439	2027-01-01 05:54:13	2027-01-01 05:54:13
1121	10	440	2027-01-01 05:54:13	2027-01-01 05:54:13
1122	10	441	2027-01-01 05:54:13	2027-01-01 05:54:13
1123	10	442	2027-01-01 05:54:13	2027-01-01 05:54:13
1124	13	1	2027-01-01 05:54:13	2027-01-01 05:54:13
1125	13	2	2027-01-01 05:54:13	2027-01-01 05:54:13
1126	13	3	2027-01-01 05:54:13	2027-01-01 05:54:13
1127	13	4	2027-01-01 05:54:13	2027-01-01 05:54:13
1128	13	6	2027-01-01 05:54:13	2027-01-01 05:54:13
1129	13	8	2027-01-01 05:54:13	2027-01-01 05:54:13
1130	13	20	2027-01-01 05:54:13	2027-01-01 05:54:13
1131	13	25	2027-01-01 05:54:13	2027-01-01 05:54:13
1132	13	30	2027-01-01 05:54:13	2027-01-01 05:54:13
1133	13	35	2027-01-01 05:54:13	2027-01-01 05:54:13
1134	13	40	2027-01-01 05:54:13	2027-01-01 05:54:13
1135	13	45	2027-01-01 05:54:13	2027-01-01 05:54:13
1136	13	50	2027-01-01 05:54:13	2027-01-01 05:54:13
1137	13	55	2027-01-01 05:54:13	2027-01-01 05:54:13
1138	13	60	2027-01-01 05:54:13	2027-01-01 05:54:13
1139	13	65	2027-01-01 05:54:13	2027-01-01 05:54:13
1140	13	70	2027-01-01 05:54:13	2027-01-01 05:54:13
1141	13	82	2027-01-01 05:54:13	2027-01-01 05:54:13
1142	13	83	2027-01-01 05:54:13	2027-01-01 05:54:13
1143	13	84	2027-01-01 05:54:13	2027-01-01 05:54:13
1144	13	86	2027-01-01 05:54:13	2027-01-01 05:54:13
1145	13	88	2027-01-01 05:54:13	2027-01-01 05:54:13
1146	13	89	2027-01-01 05:54:13	2027-01-01 05:54:13
1147	13	91	2027-01-01 05:54:13	2027-01-01 05:54:13
1148	13	93	2027-01-01 05:54:13	2027-01-01 05:54:13
1149	13	94	2027-01-01 05:54:13	2027-01-01 05:54:13
1150	13	95	2027-01-01 05:54:13	2027-01-01 05:54:13
1151	13	97	2027-01-01 05:54:13	2027-01-01 05:54:13
1152	13	98	2027-01-01 05:54:13	2027-01-01 05:54:13
1153	13	99	2027-01-01 05:54:13	2027-01-01 05:54:13
1154	13	100	2027-01-01 05:54:13	2027-01-01 05:54:13
1155	13	102	2027-01-01 05:54:13	2027-01-01 05:54:13
1156	13	103	2027-01-01 05:54:13	2027-01-01 05:54:13
1157	13	104	2027-01-01 05:54:13	2027-01-01 05:54:13
1158	13	105	2027-01-01 05:54:13	2027-01-01 05:54:13
1159	13	108	2027-01-01 05:54:13	2027-01-01 05:54:13
1160	13	109	2027-01-01 05:54:13	2027-01-01 05:54:13
1161	13	110	2027-01-01 05:54:13	2027-01-01 05:54:13
1162	13	111	2027-01-01 05:54:13	2027-01-01 05:54:13
1163	13	113	2027-01-01 05:54:13	2027-01-01 05:54:13
1164	13	114	2027-01-01 05:54:13	2027-01-01 05:54:13
1165	13	115	2027-01-01 05:54:13	2027-01-01 05:54:13
1166	13	116	2027-01-01 05:54:13	2027-01-01 05:54:13
1167	13	118	2027-01-01 05:54:13	2027-01-01 05:54:13
1168	13	121	2027-01-01 05:54:13	2027-01-01 05:54:13
1169	13	122	2027-01-01 05:54:13	2027-01-01 05:54:13
1170	13	124	2027-01-01 05:54:13	2027-01-01 05:54:13
1171	13	125	2027-01-01 05:54:13	2027-01-01 05:54:13
1172	13	128	2027-01-01 05:54:13	2027-01-01 05:54:13
1173	13	130	2027-01-01 05:54:13	2027-01-01 05:54:13
1174	13	132	2027-01-01 05:54:13	2027-01-01 05:54:13
1175	13	133	2027-01-01 05:54:13	2027-01-01 05:54:13
1176	13	134	2027-01-01 05:54:13	2027-01-01 05:54:13
1177	13	136	2027-01-01 05:54:13	2027-01-01 05:54:13
1178	13	138	2027-01-01 05:54:13	2027-01-01 05:54:13
1179	13	139	2027-01-01 05:54:13	2027-01-01 05:54:13
1180	13	140	2027-01-01 05:54:13	2027-01-01 05:54:13
1181	13	142	2027-01-01 05:54:13	2027-01-01 05:54:13
1182	13	143	2027-01-01 05:54:13	2027-01-01 05:54:13
1183	13	144	2027-01-01 05:54:13	2027-01-01 05:54:13
1184	13	145	2027-01-01 05:54:13	2027-01-01 05:54:13
1185	13	147	2027-01-01 05:54:13	2027-01-01 05:54:13
1186	13	148	2027-01-01 05:54:13	2027-01-01 05:54:13
1187	13	149	2027-01-01 05:54:13	2027-01-01 05:54:13
1188	13	150	2027-01-01 05:54:13	2027-01-01 05:54:13
1189	13	152	2027-01-01 05:54:13	2027-01-01 05:54:13
1190	13	153	2027-01-01 05:54:13	2027-01-01 05:54:13
1191	13	154	2027-01-01 05:54:13	2027-01-01 05:54:13
1192	13	155	2027-01-01 05:54:13	2027-01-01 05:54:13
1193	13	156	2027-01-01 05:54:13	2027-01-01 05:54:13
1194	13	159	2027-01-01 05:54:13	2027-01-01 05:54:13
1195	13	160	2027-01-01 05:54:13	2027-01-01 05:54:13
1196	13	161	2027-01-01 05:54:13	2027-01-01 05:54:13
1197	13	163	2027-01-01 05:54:13	2027-01-01 05:54:13
1198	13	164	2027-01-01 05:54:13	2027-01-01 05:54:13
1199	13	165	2027-01-01 05:54:13	2027-01-01 05:54:13
1200	13	166	2027-01-01 05:54:13	2027-01-01 05:54:13
1201	13	172	2027-01-01 05:54:13	2027-01-01 05:54:13
1202	13	173	2027-01-01 05:54:13	2027-01-01 05:54:13
1203	13	174	2027-01-01 05:54:13	2027-01-01 05:54:13
1204	13	176	2027-01-01 05:54:13	2027-01-01 05:54:13
1205	13	177	2027-01-01 05:54:13	2027-01-01 05:54:13
1206	13	179	2027-01-01 05:54:13	2027-01-01 05:54:13
1207	13	180	2027-01-01 05:54:13	2027-01-01 05:54:13
1208	13	182	2027-01-01 05:54:13	2027-01-01 05:54:13
1209	13	183	2027-01-01 05:54:13	2027-01-01 05:54:13
1210	13	184	2027-01-01 05:54:13	2027-01-01 05:54:13
1211	13	185	2027-01-01 05:54:13	2027-01-01 05:54:13
1212	13	187	2027-01-01 05:54:13	2027-01-01 05:54:13
1213	13	189	2027-01-01 05:54:13	2027-01-01 05:54:13
1214	13	190	2027-01-01 05:54:13	2027-01-01 05:54:13
1215	13	191	2027-01-01 05:54:13	2027-01-01 05:54:13
1216	13	195	2027-01-01 05:54:13	2027-01-01 05:54:13
1217	13	196	2027-01-01 05:54:13	2027-01-01 05:54:13
1218	13	197	2027-01-01 05:54:13	2027-01-01 05:54:13
1219	13	198	2027-01-01 05:54:13	2027-01-01 05:54:13
1220	13	199	2027-01-01 05:54:13	2027-01-01 05:54:13
1221	13	201	2027-01-01 05:54:13	2027-01-01 05:54:13
1222	13	202	2027-01-01 05:54:13	2027-01-01 05:54:13
1223	13	203	2027-01-01 05:54:13	2027-01-01 05:54:13
1224	13	206	2027-01-01 05:54:13	2027-01-01 05:54:13
1225	13	207	2027-01-01 05:54:13	2027-01-01 05:54:13
1226	13	208	2027-01-01 05:54:13	2027-01-01 05:54:13
1227	13	210	2027-01-01 05:54:13	2027-01-01 05:54:13
1228	13	211	2027-01-01 05:54:13	2027-01-01 05:54:13
1229	13	212	2027-01-01 05:54:13	2027-01-01 05:54:13
1230	13	215	2027-01-01 05:54:13	2027-01-01 05:54:13
1231	13	216	2027-01-01 05:54:13	2027-01-01 05:54:13
1232	13	217	2027-01-01 05:54:13	2027-01-01 05:54:13
1233	13	221	2027-01-01 05:54:13	2027-01-01 05:54:13
1234	13	222	2027-01-01 05:54:13	2027-01-01 05:54:13
1235	13	223	2027-01-01 05:54:13	2027-01-01 05:54:13
1236	13	225	2027-01-01 05:54:13	2027-01-01 05:54:13
1237	13	226	2027-01-01 05:54:13	2027-01-01 05:54:13
1238	13	227	2027-01-01 05:54:13	2027-01-01 05:54:13
1239	13	228	2027-01-01 05:54:13	2027-01-01 05:54:13
1240	13	230	2027-01-01 05:54:13	2027-01-01 05:54:13
1241	13	231	2027-01-01 05:54:13	2027-01-01 05:54:13
1242	13	232	2027-01-01 05:54:13	2027-01-01 05:54:13
1243	13	234	2027-01-01 05:54:13	2027-01-01 05:54:13
1244	13	235	2027-01-01 05:54:13	2027-01-01 05:54:13
1245	13	236	2027-01-01 05:54:13	2027-01-01 05:54:13
1246	13	242	2027-01-01 05:54:13	2027-01-01 05:54:13
1247	13	243	2027-01-01 05:54:13	2027-01-01 05:54:13
1248	13	244	2027-01-01 05:54:13	2027-01-01 05:54:13
1249	13	246	2027-01-01 05:54:13	2027-01-01 05:54:13
1250	13	247	2027-01-01 05:54:13	2027-01-01 05:54:13
1251	13	248	2027-01-01 05:54:13	2027-01-01 05:54:13
1252	13	250	2027-01-01 05:54:13	2027-01-01 05:54:13
1253	13	251	2027-01-01 05:54:13	2027-01-01 05:54:13
1254	13	252	2027-01-01 05:54:13	2027-01-01 05:54:13
1255	13	255	2027-01-01 05:54:13	2027-01-01 05:54:13
1256	13	256	2027-01-01 05:54:13	2027-01-01 05:54:13
1257	13	257	2027-01-01 05:54:13	2027-01-01 05:54:13
1258	13	258	2027-01-01 05:54:13	2027-01-01 05:54:13
1259	13	260	2027-01-01 05:54:13	2027-01-01 05:54:13
1260	13	261	2027-01-01 05:54:13	2027-01-01 05:54:13
1261	13	262	2027-01-01 05:54:13	2027-01-01 05:54:13
1262	13	264	2027-01-01 05:54:13	2027-01-01 05:54:13
1263	13	265	2027-01-01 05:54:13	2027-01-01 05:54:13
1264	13	266	2027-01-01 05:54:13	2027-01-01 05:54:13
1265	13	269	2027-01-01 05:54:13	2027-01-01 05:54:13
1266	13	270	2027-01-01 05:54:13	2027-01-01 05:54:13
1267	13	271	2027-01-01 05:54:13	2027-01-01 05:54:13
1268	13	274	2027-01-01 05:54:13	2027-01-01 05:54:13
1269	13	275	2027-01-01 05:54:13	2027-01-01 05:54:13
1270	13	277	2027-01-01 05:54:13	2027-01-01 05:54:13
1271	13	278	2027-01-01 05:54:13	2027-01-01 05:54:13
1272	13	279	2027-01-01 05:54:13	2027-01-01 05:54:13
1273	13	281	2027-01-01 05:54:13	2027-01-01 05:54:13
1274	13	282	2027-01-01 05:54:13	2027-01-01 05:54:13
1275	13	283	2027-01-01 05:54:13	2027-01-01 05:54:13
1276	13	285	2027-01-01 05:54:13	2027-01-01 05:54:13
1277	13	286	2027-01-01 05:54:13	2027-01-01 05:54:13
1278	13	287	2027-01-01 05:54:13	2027-01-01 05:54:13
1279	13	289	2027-01-01 05:54:13	2027-01-01 05:54:13
1280	13	290	2027-01-01 05:54:13	2027-01-01 05:54:13
1281	13	291	2027-01-01 05:54:13	2027-01-01 05:54:13
1282	13	294	2027-01-01 05:54:13	2027-01-01 05:54:13
1283	13	295	2027-01-01 05:54:13	2027-01-01 05:54:13
1284	13	297	2027-01-01 05:54:13	2027-01-01 05:54:13
1285	13	300	2027-01-01 05:54:13	2027-01-01 05:54:13
1286	13	301	2027-01-01 05:54:13	2027-01-01 05:54:13
1287	13	302	2027-01-01 05:54:13	2027-01-01 05:54:13
1288	13	303	2027-01-01 05:54:13	2027-01-01 05:54:13
1289	13	304	2027-01-01 05:54:13	2027-01-01 05:54:13
1290	13	305	2027-01-01 05:54:13	2027-01-01 05:54:13
1291	13	306	2027-01-01 05:54:13	2027-01-01 05:54:13
1292	13	309	2027-01-01 05:54:13	2027-01-01 05:54:13
1293	13	310	2027-01-01 05:54:13	2027-01-01 05:54:13
1294	13	311	2027-01-01 05:54:13	2027-01-01 05:54:13
1295	13	314	2027-01-01 05:54:13	2027-01-01 05:54:13
1296	13	315	2027-01-01 05:54:13	2027-01-01 05:54:13
1297	13	316	2027-01-01 05:54:13	2027-01-01 05:54:13
1298	13	318	2027-01-01 05:54:13	2027-01-01 05:54:13
1299	13	319	2027-01-01 05:54:13	2027-01-01 05:54:13
1300	13	320	2027-01-01 05:54:13	2027-01-01 05:54:13
1301	13	322	2027-01-01 05:54:13	2027-01-01 05:54:13
1302	13	323	2027-01-01 05:54:13	2027-01-01 05:54:13
1303	13	324	2027-01-01 05:54:13	2027-01-01 05:54:13
1304	13	326	2027-01-01 05:54:13	2027-01-01 05:54:13
1305	13	327	2027-01-01 05:54:13	2027-01-01 05:54:13
1306	13	328	2027-01-01 05:54:13	2027-01-01 05:54:13
1307	13	329	2027-01-01 05:54:13	2027-01-01 05:54:13
1308	13	330	2027-01-01 05:54:13	2027-01-01 05:54:13
1309	13	331	2027-01-01 05:54:13	2027-01-01 05:54:13
1310	13	333	2027-01-01 05:54:13	2027-01-01 05:54:13
1311	13	334	2027-01-01 05:54:13	2027-01-01 05:54:13
1312	13	336	2027-01-01 05:54:13	2027-01-01 05:54:13
1313	13	337	2027-01-01 05:54:13	2027-01-01 05:54:13
1314	13	338	2027-01-01 05:54:13	2027-01-01 05:54:13
1315	13	340	2027-01-01 05:54:13	2027-01-01 05:54:13
1316	13	341	2027-01-01 05:54:13	2027-01-01 05:54:13
1317	13	343	2027-01-01 05:54:13	2027-01-01 05:54:13
1318	13	344	2027-01-01 05:54:13	2027-01-01 05:54:13
1319	13	345	2027-01-01 05:54:13	2027-01-01 05:54:13
1320	13	346	2027-01-01 05:54:13	2027-01-01 05:54:13
1321	13	347	2027-01-01 05:54:13	2027-01-01 05:54:13
1322	13	351	2027-01-01 05:54:13	2027-01-01 05:54:13
1323	13	352	2027-01-01 05:54:13	2027-01-01 05:54:13
1324	13	353	2027-01-01 05:54:13	2027-01-01 05:54:13
1325	13	355	2027-01-01 05:54:13	2027-01-01 05:54:13
1326	13	356	2027-01-01 05:54:13	2027-01-01 05:54:13
1327	13	357	2027-01-01 05:54:13	2027-01-01 05:54:13
1328	13	359	2027-01-01 05:54:13	2027-01-01 05:54:13
1329	13	360	2027-01-01 05:54:13	2027-01-01 05:54:13
1330	13	361	2027-01-01 05:54:13	2027-01-01 05:54:13
1331	13	363	2027-01-01 05:54:13	2027-01-01 05:54:13
1332	13	364	2027-01-01 05:54:13	2027-01-01 05:54:13
1333	13	365	2027-01-01 05:54:13	2027-01-01 05:54:13
1334	13	366	2027-01-01 05:54:13	2027-01-01 05:54:13
1335	13	368	2027-01-01 05:54:13	2027-01-01 05:54:13
1336	13	369	2027-01-01 05:54:13	2027-01-01 05:54:13
1337	13	370	2027-01-01 05:54:13	2027-01-01 05:54:13
1338	13	371	2027-01-01 05:54:13	2027-01-01 05:54:13
1339	13	373	2027-01-01 05:54:13	2027-01-01 05:54:13
1340	13	374	2027-01-01 05:54:13	2027-01-01 05:54:13
1341	13	375	2027-01-01 05:54:13	2027-01-01 05:54:13
1342	13	376	2027-01-01 05:54:13	2027-01-01 05:54:13
1343	13	381	2027-01-01 05:54:13	2027-01-01 05:54:13
1344	13	383	2027-01-01 05:54:13	2027-01-01 05:54:13
1345	13	386	2027-01-01 05:54:13	2027-01-01 05:54:13
1346	13	387	2027-01-01 05:54:13	2027-01-01 05:54:13
1347	13	388	2027-01-01 05:54:13	2027-01-01 05:54:13
1348	13	389	2027-01-01 05:54:13	2027-01-01 05:54:13
1349	13	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1350	13	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1351	13	429	2027-01-01 05:54:13	2027-01-01 05:54:13
1352	13	430	2027-01-01 05:54:13	2027-01-01 05:54:13
1353	13	431	2027-01-01 05:54:13	2027-01-01 05:54:13
1354	13	433	2027-01-01 05:54:13	2027-01-01 05:54:13
1355	13	435	2027-01-01 05:54:13	2027-01-01 05:54:13
1356	13	438	2027-01-01 05:54:13	2027-01-01 05:54:13
1357	11	1	2027-01-01 05:54:13	2027-01-01 05:54:13
1358	11	2	2027-01-01 05:54:13	2027-01-01 05:54:13
1359	11	3	2027-01-01 05:54:13	2027-01-01 05:54:13
1360	11	4	2027-01-01 05:54:13	2027-01-01 05:54:13
1361	11	6	2027-01-01 05:54:13	2027-01-01 05:54:13
1362	11	8	2027-01-01 05:54:13	2027-01-01 05:54:13
1363	11	20	2027-01-01 05:54:13	2027-01-01 05:54:13
1364	11	25	2027-01-01 05:54:13	2027-01-01 05:54:13
1365	11	30	2027-01-01 05:54:13	2027-01-01 05:54:13
1366	11	35	2027-01-01 05:54:13	2027-01-01 05:54:13
1367	11	40	2027-01-01 05:54:13	2027-01-01 05:54:13
1368	11	45	2027-01-01 05:54:13	2027-01-01 05:54:13
1369	11	50	2027-01-01 05:54:13	2027-01-01 05:54:13
1370	11	55	2027-01-01 05:54:13	2027-01-01 05:54:13
1371	11	60	2027-01-01 05:54:13	2027-01-01 05:54:13
1372	11	65	2027-01-01 05:54:13	2027-01-01 05:54:13
1373	11	70	2027-01-01 05:54:13	2027-01-01 05:54:13
1374	11	82	2027-01-01 05:54:13	2027-01-01 05:54:13
1375	11	83	2027-01-01 05:54:13	2027-01-01 05:54:13
1376	11	84	2027-01-01 05:54:13	2027-01-01 05:54:13
1377	11	86	2027-01-01 05:54:13	2027-01-01 05:54:13
1378	11	88	2027-01-01 05:54:13	2027-01-01 05:54:13
1379	11	89	2027-01-01 05:54:13	2027-01-01 05:54:13
1380	11	91	2027-01-01 05:54:13	2027-01-01 05:54:13
1381	11	93	2027-01-01 05:54:13	2027-01-01 05:54:13
1382	11	94	2027-01-01 05:54:13	2027-01-01 05:54:13
1383	11	95	2027-01-01 05:54:13	2027-01-01 05:54:13
1384	11	97	2027-01-01 05:54:13	2027-01-01 05:54:13
1385	11	98	2027-01-01 05:54:13	2027-01-01 05:54:13
1386	11	99	2027-01-01 05:54:13	2027-01-01 05:54:13
1387	11	100	2027-01-01 05:54:13	2027-01-01 05:54:13
1388	11	102	2027-01-01 05:54:13	2027-01-01 05:54:13
1389	11	103	2027-01-01 05:54:13	2027-01-01 05:54:13
1390	11	104	2027-01-01 05:54:13	2027-01-01 05:54:13
1391	11	105	2027-01-01 05:54:13	2027-01-01 05:54:13
1392	11	108	2027-01-01 05:54:13	2027-01-01 05:54:13
1393	11	109	2027-01-01 05:54:13	2027-01-01 05:54:13
1394	11	110	2027-01-01 05:54:13	2027-01-01 05:54:13
1395	11	111	2027-01-01 05:54:13	2027-01-01 05:54:13
1396	11	113	2027-01-01 05:54:13	2027-01-01 05:54:13
1397	11	114	2027-01-01 05:54:13	2027-01-01 05:54:13
1398	11	115	2027-01-01 05:54:13	2027-01-01 05:54:13
1399	11	116	2027-01-01 05:54:13	2027-01-01 05:54:13
1400	11	118	2027-01-01 05:54:13	2027-01-01 05:54:13
1401	11	121	2027-01-01 05:54:13	2027-01-01 05:54:13
1402	11	122	2027-01-01 05:54:13	2027-01-01 05:54:13
1403	11	124	2027-01-01 05:54:13	2027-01-01 05:54:13
1404	11	125	2027-01-01 05:54:13	2027-01-01 05:54:13
1405	11	128	2027-01-01 05:54:13	2027-01-01 05:54:13
1406	11	130	2027-01-01 05:54:13	2027-01-01 05:54:13
1407	11	132	2027-01-01 05:54:13	2027-01-01 05:54:13
1408	11	133	2027-01-01 05:54:13	2027-01-01 05:54:13
1409	11	134	2027-01-01 05:54:13	2027-01-01 05:54:13
1410	11	136	2027-01-01 05:54:13	2027-01-01 05:54:13
1411	11	138	2027-01-01 05:54:13	2027-01-01 05:54:13
1412	11	139	2027-01-01 05:54:13	2027-01-01 05:54:13
1413	11	140	2027-01-01 05:54:13	2027-01-01 05:54:13
1414	11	142	2027-01-01 05:54:13	2027-01-01 05:54:13
1415	11	143	2027-01-01 05:54:13	2027-01-01 05:54:13
1416	11	144	2027-01-01 05:54:13	2027-01-01 05:54:13
1417	11	145	2027-01-01 05:54:13	2027-01-01 05:54:13
1418	11	147	2027-01-01 05:54:13	2027-01-01 05:54:13
1419	11	148	2027-01-01 05:54:13	2027-01-01 05:54:13
1420	11	149	2027-01-01 05:54:13	2027-01-01 05:54:13
1421	11	150	2027-01-01 05:54:13	2027-01-01 05:54:13
1422	11	152	2027-01-01 05:54:13	2027-01-01 05:54:13
1423	11	153	2027-01-01 05:54:13	2027-01-01 05:54:13
1424	11	154	2027-01-01 05:54:13	2027-01-01 05:54:13
1425	11	155	2027-01-01 05:54:13	2027-01-01 05:54:13
1426	11	156	2027-01-01 05:54:13	2027-01-01 05:54:13
1427	11	159	2027-01-01 05:54:13	2027-01-01 05:54:13
1428	11	160	2027-01-01 05:54:13	2027-01-01 05:54:13
1429	11	161	2027-01-01 05:54:13	2027-01-01 05:54:13
1430	11	163	2027-01-01 05:54:13	2027-01-01 05:54:13
1431	11	164	2027-01-01 05:54:13	2027-01-01 05:54:13
1432	11	165	2027-01-01 05:54:13	2027-01-01 05:54:13
1433	11	166	2027-01-01 05:54:13	2027-01-01 05:54:13
1434	11	167	2027-01-01 05:54:13	2027-01-01 05:54:13
1435	11	168	2027-01-01 05:54:13	2027-01-01 05:54:13
1436	11	169	2027-01-01 05:54:13	2027-01-01 05:54:13
1437	11	172	2027-01-01 05:54:13	2027-01-01 05:54:13
1438	11	173	2027-01-01 05:54:13	2027-01-01 05:54:13
1439	11	174	2027-01-01 05:54:13	2027-01-01 05:54:13
1440	11	176	2027-01-01 05:54:13	2027-01-01 05:54:13
1441	11	177	2027-01-01 05:54:13	2027-01-01 05:54:13
1442	11	179	2027-01-01 05:54:13	2027-01-01 05:54:13
1443	11	180	2027-01-01 05:54:13	2027-01-01 05:54:13
1444	11	182	2027-01-01 05:54:13	2027-01-01 05:54:13
1445	11	183	2027-01-01 05:54:13	2027-01-01 05:54:13
1446	11	184	2027-01-01 05:54:13	2027-01-01 05:54:13
1447	11	185	2027-01-01 05:54:13	2027-01-01 05:54:13
1448	11	187	2027-01-01 05:54:13	2027-01-01 05:54:13
1449	11	188	2027-01-01 05:54:13	2027-01-01 05:54:13
1450	11	189	2027-01-01 05:54:13	2027-01-01 05:54:13
1451	11	190	2027-01-01 05:54:13	2027-01-01 05:54:13
1452	11	191	2027-01-01 05:54:13	2027-01-01 05:54:13
1453	11	195	2027-01-01 05:54:13	2027-01-01 05:54:13
1454	11	196	2027-01-01 05:54:13	2027-01-01 05:54:13
1455	11	197	2027-01-01 05:54:13	2027-01-01 05:54:13
1456	11	198	2027-01-01 05:54:13	2027-01-01 05:54:13
1457	11	199	2027-01-01 05:54:13	2027-01-01 05:54:13
1458	11	201	2027-01-01 05:54:13	2027-01-01 05:54:13
1459	11	202	2027-01-01 05:54:13	2027-01-01 05:54:13
1460	11	203	2027-01-01 05:54:13	2027-01-01 05:54:13
1461	11	206	2027-01-01 05:54:13	2027-01-01 05:54:13
1462	11	207	2027-01-01 05:54:13	2027-01-01 05:54:13
1463	11	208	2027-01-01 05:54:13	2027-01-01 05:54:13
1464	11	210	2027-01-01 05:54:13	2027-01-01 05:54:13
1465	11	211	2027-01-01 05:54:13	2027-01-01 05:54:13
1466	11	212	2027-01-01 05:54:13	2027-01-01 05:54:13
1467	11	215	2027-01-01 05:54:13	2027-01-01 05:54:13
1468	11	216	2027-01-01 05:54:13	2027-01-01 05:54:13
1469	11	217	2027-01-01 05:54:13	2027-01-01 05:54:13
1470	11	221	2027-01-01 05:54:13	2027-01-01 05:54:13
1471	11	222	2027-01-01 05:54:13	2027-01-01 05:54:13
1472	11	223	2027-01-01 05:54:13	2027-01-01 05:54:13
1473	11	225	2027-01-01 05:54:13	2027-01-01 05:54:13
1474	11	226	2027-01-01 05:54:13	2027-01-01 05:54:13
1475	11	227	2027-01-01 05:54:13	2027-01-01 05:54:13
1476	11	228	2027-01-01 05:54:13	2027-01-01 05:54:13
1477	11	230	2027-01-01 05:54:13	2027-01-01 05:54:13
1478	11	231	2027-01-01 05:54:13	2027-01-01 05:54:13
1479	11	232	2027-01-01 05:54:13	2027-01-01 05:54:13
1480	11	234	2027-01-01 05:54:13	2027-01-01 05:54:13
1481	11	235	2027-01-01 05:54:13	2027-01-01 05:54:13
1482	11	236	2027-01-01 05:54:13	2027-01-01 05:54:13
1483	11	242	2027-01-01 05:54:13	2027-01-01 05:54:13
1484	11	243	2027-01-01 05:54:13	2027-01-01 05:54:13
1485	11	244	2027-01-01 05:54:13	2027-01-01 05:54:13
1486	11	246	2027-01-01 05:54:13	2027-01-01 05:54:13
1487	11	247	2027-01-01 05:54:13	2027-01-01 05:54:13
1488	11	248	2027-01-01 05:54:13	2027-01-01 05:54:13
1489	11	250	2027-01-01 05:54:13	2027-01-01 05:54:13
1490	11	251	2027-01-01 05:54:13	2027-01-01 05:54:13
1491	11	252	2027-01-01 05:54:13	2027-01-01 05:54:13
1492	11	255	2027-01-01 05:54:13	2027-01-01 05:54:13
1493	11	256	2027-01-01 05:54:13	2027-01-01 05:54:13
1494	11	257	2027-01-01 05:54:13	2027-01-01 05:54:13
1495	11	258	2027-01-01 05:54:13	2027-01-01 05:54:13
1496	11	260	2027-01-01 05:54:13	2027-01-01 05:54:13
1497	11	261	2027-01-01 05:54:13	2027-01-01 05:54:13
1498	11	262	2027-01-01 05:54:13	2027-01-01 05:54:13
1499	11	264	2027-01-01 05:54:13	2027-01-01 05:54:13
1500	11	265	2027-01-01 05:54:13	2027-01-01 05:54:13
1501	11	266	2027-01-01 05:54:13	2027-01-01 05:54:13
1502	11	269	2027-01-01 05:54:13	2027-01-01 05:54:13
1503	11	270	2027-01-01 05:54:13	2027-01-01 05:54:13
1504	11	271	2027-01-01 05:54:13	2027-01-01 05:54:13
1505	11	274	2027-01-01 05:54:13	2027-01-01 05:54:13
1506	11	275	2027-01-01 05:54:13	2027-01-01 05:54:13
1507	11	277	2027-01-01 05:54:13	2027-01-01 05:54:13
1508	11	278	2027-01-01 05:54:13	2027-01-01 05:54:13
1509	11	279	2027-01-01 05:54:13	2027-01-01 05:54:13
1510	11	281	2027-01-01 05:54:13	2027-01-01 05:54:13
1511	11	282	2027-01-01 05:54:13	2027-01-01 05:54:13
1512	11	283	2027-01-01 05:54:13	2027-01-01 05:54:13
1513	11	285	2027-01-01 05:54:13	2027-01-01 05:54:13
1514	11	286	2027-01-01 05:54:13	2027-01-01 05:54:13
1515	11	287	2027-01-01 05:54:13	2027-01-01 05:54:13
1516	11	289	2027-01-01 05:54:13	2027-01-01 05:54:13
1517	11	290	2027-01-01 05:54:13	2027-01-01 05:54:13
1518	11	291	2027-01-01 05:54:13	2027-01-01 05:54:13
1519	11	294	2027-01-01 05:54:13	2027-01-01 05:54:13
1520	11	295	2027-01-01 05:54:13	2027-01-01 05:54:13
1521	11	297	2027-01-01 05:54:13	2027-01-01 05:54:13
1522	11	300	2027-01-01 05:54:13	2027-01-01 05:54:13
1523	11	301	2027-01-01 05:54:13	2027-01-01 05:54:13
1524	11	302	2027-01-01 05:54:13	2027-01-01 05:54:13
1525	11	303	2027-01-01 05:54:13	2027-01-01 05:54:13
1526	11	304	2027-01-01 05:54:13	2027-01-01 05:54:13
1527	11	305	2027-01-01 05:54:13	2027-01-01 05:54:13
1528	11	306	2027-01-01 05:54:13	2027-01-01 05:54:13
1529	11	309	2027-01-01 05:54:13	2027-01-01 05:54:13
1530	11	310	2027-01-01 05:54:13	2027-01-01 05:54:13
1531	11	311	2027-01-01 05:54:13	2027-01-01 05:54:13
1532	11	314	2027-01-01 05:54:13	2027-01-01 05:54:13
1533	11	315	2027-01-01 05:54:13	2027-01-01 05:54:13
1534	11	316	2027-01-01 05:54:13	2027-01-01 05:54:13
1535	11	318	2027-01-01 05:54:13	2027-01-01 05:54:13
1536	11	319	2027-01-01 05:54:13	2027-01-01 05:54:13
1537	11	320	2027-01-01 05:54:13	2027-01-01 05:54:13
1538	11	322	2027-01-01 05:54:13	2027-01-01 05:54:13
1539	11	323	2027-01-01 05:54:13	2027-01-01 05:54:13
1540	11	324	2027-01-01 05:54:13	2027-01-01 05:54:13
1541	11	326	2027-01-01 05:54:13	2027-01-01 05:54:13
1542	11	327	2027-01-01 05:54:13	2027-01-01 05:54:13
1543	11	328	2027-01-01 05:54:13	2027-01-01 05:54:13
1544	11	329	2027-01-01 05:54:13	2027-01-01 05:54:13
1545	11	330	2027-01-01 05:54:13	2027-01-01 05:54:13
1546	11	331	2027-01-01 05:54:13	2027-01-01 05:54:13
1547	11	333	2027-01-01 05:54:13	2027-01-01 05:54:13
1548	11	334	2027-01-01 05:54:13	2027-01-01 05:54:13
1549	11	336	2027-01-01 05:54:13	2027-01-01 05:54:13
1550	11	337	2027-01-01 05:54:13	2027-01-01 05:54:13
1551	11	338	2027-01-01 05:54:13	2027-01-01 05:54:13
1552	11	340	2027-01-01 05:54:13	2027-01-01 05:54:13
1553	11	341	2027-01-01 05:54:13	2027-01-01 05:54:13
1554	11	343	2027-01-01 05:54:13	2027-01-01 05:54:13
1555	11	344	2027-01-01 05:54:13	2027-01-01 05:54:13
1556	11	345	2027-01-01 05:54:13	2027-01-01 05:54:13
1557	11	346	2027-01-01 05:54:13	2027-01-01 05:54:13
1558	11	347	2027-01-01 05:54:13	2027-01-01 05:54:13
1559	11	351	2027-01-01 05:54:13	2027-01-01 05:54:13
1560	11	352	2027-01-01 05:54:13	2027-01-01 05:54:13
1561	11	353	2027-01-01 05:54:13	2027-01-01 05:54:13
1562	11	355	2027-01-01 05:54:13	2027-01-01 05:54:13
1563	11	356	2027-01-01 05:54:13	2027-01-01 05:54:13
1564	11	357	2027-01-01 05:54:13	2027-01-01 05:54:13
1565	11	359	2027-01-01 05:54:13	2027-01-01 05:54:13
1566	11	360	2027-01-01 05:54:13	2027-01-01 05:54:13
1567	11	361	2027-01-01 05:54:13	2027-01-01 05:54:13
1568	11	363	2027-01-01 05:54:13	2027-01-01 05:54:13
1569	11	364	2027-01-01 05:54:13	2027-01-01 05:54:13
1570	11	365	2027-01-01 05:54:13	2027-01-01 05:54:13
1571	11	366	2027-01-01 05:54:13	2027-01-01 05:54:13
1572	11	368	2027-01-01 05:54:13	2027-01-01 05:54:13
1573	11	369	2027-01-01 05:54:13	2027-01-01 05:54:13
1574	11	370	2027-01-01 05:54:13	2027-01-01 05:54:13
1575	11	371	2027-01-01 05:54:13	2027-01-01 05:54:13
1576	11	373	2027-01-01 05:54:13	2027-01-01 05:54:13
1577	11	374	2027-01-01 05:54:13	2027-01-01 05:54:13
1578	11	375	2027-01-01 05:54:13	2027-01-01 05:54:13
1579	11	376	2027-01-01 05:54:13	2027-01-01 05:54:13
1580	11	381	2027-01-01 05:54:13	2027-01-01 05:54:13
1581	11	383	2027-01-01 05:54:13	2027-01-01 05:54:13
1582	11	386	2027-01-01 05:54:13	2027-01-01 05:54:13
1583	11	387	2027-01-01 05:54:13	2027-01-01 05:54:13
1584	11	388	2027-01-01 05:54:13	2027-01-01 05:54:13
1585	11	389	2027-01-01 05:54:13	2027-01-01 05:54:13
1586	11	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1587	11	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1588	11	429	2027-01-01 05:54:13	2027-01-01 05:54:13
1589	11	430	2027-01-01 05:54:13	2027-01-01 05:54:13
1590	11	431	2027-01-01 05:54:13	2027-01-01 05:54:13
1591	11	433	2027-01-01 05:54:13	2027-01-01 05:54:13
1592	11	435	2027-01-01 05:54:13	2027-01-01 05:54:13
1593	11	438	2027-01-01 05:54:13	2027-01-01 05:54:13
1594	14	3	2027-01-01 05:54:13	2027-01-01 05:54:13
1595	14	88	2027-01-01 05:54:13	2027-01-01 05:54:13
1596	14	94	2027-01-01 05:54:13	2027-01-01 05:54:13
1597	14	99	2027-01-01 05:54:13	2027-01-01 05:54:13
1598	14	109	2027-01-01 05:54:13	2027-01-01 05:54:13
1599	14	153	2027-01-01 05:54:13	2027-01-01 05:54:13
1600	14	155	2027-01-01 05:54:13	2027-01-01 05:54:13
1601	14	160	2027-01-01 05:54:13	2027-01-01 05:54:13
1602	14	162	2027-01-01 05:54:13	2027-01-01 05:54:13
1603	14	173	2027-01-01 05:54:13	2027-01-01 05:54:13
1604	14	176	2027-01-01 05:54:13	2027-01-01 05:54:13
1605	14	179	2027-01-01 05:54:13	2027-01-01 05:54:13
1606	14	345	2027-01-01 05:54:13	2027-01-01 05:54:13
1607	14	359	2027-01-01 05:54:13	2027-01-01 05:54:13
1608	14	363	2027-01-01 05:54:13	2027-01-01 05:54:13
1609	14	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1610	14	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1611	12	3	2027-01-01 05:54:13	2027-01-01 05:54:13
1612	12	88	2027-01-01 05:54:13	2027-01-01 05:54:13
1613	12	94	2027-01-01 05:54:13	2027-01-01 05:54:13
1614	12	99	2027-01-01 05:54:13	2027-01-01 05:54:13
1615	12	109	2027-01-01 05:54:13	2027-01-01 05:54:13
1616	12	114	2027-01-01 05:54:13	2027-01-01 05:54:13
1617	12	116	2027-01-01 05:54:13	2027-01-01 05:54:13
1618	12	133	2027-01-01 05:54:13	2027-01-01 05:54:13
1619	12	153	2027-01-01 05:54:13	2027-01-01 05:54:13
1620	12	155	2027-01-01 05:54:13	2027-01-01 05:54:13
1621	12	160	2027-01-01 05:54:13	2027-01-01 05:54:13
1622	12	162	2027-01-01 05:54:13	2027-01-01 05:54:13
1623	12	173	2027-01-01 05:54:13	2027-01-01 05:54:13
1624	12	176	2027-01-01 05:54:13	2027-01-01 05:54:13
1625	12	179	2027-01-01 05:54:13	2027-01-01 05:54:13
1626	12	345	2027-01-01 05:54:13	2027-01-01 05:54:13
1627	12	359	2027-01-01 05:54:13	2027-01-01 05:54:13
1628	12	363	2027-01-01 05:54:13	2027-01-01 05:54:13
1629	12	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1630	12	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1631	15	3	2027-01-01 05:54:13	2027-01-01 05:54:13
1632	15	88	2027-01-01 05:54:13	2027-01-01 05:54:13
1633	15	94	2027-01-01 05:54:13	2027-01-01 05:54:13
1634	15	99	2027-01-01 05:54:13	2027-01-01 05:54:13
1635	15	109	2027-01-01 05:54:13	2027-01-01 05:54:13
1636	15	222	2027-01-01 05:54:13	2027-01-01 05:54:13
1637	15	225	2027-01-01 05:54:13	2027-01-01 05:54:13
1638	15	242	2027-01-01 05:54:13	2027-01-01 05:54:13
1639	15	300	2027-01-01 05:54:13	2027-01-01 05:54:13
1640	15	309	2027-01-01 05:54:13	2027-01-01 05:54:13
1641	15	359	2027-01-01 05:54:13	2027-01-01 05:54:13
1642	15	363	2027-01-01 05:54:13	2027-01-01 05:54:13
1643	15	368	2027-01-01 05:54:13	2027-01-01 05:54:13
1644	15	374	2027-01-01 05:54:13	2027-01-01 05:54:13
1645	15	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1646	15	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1647	15	430	2027-01-01 05:54:13	2027-01-01 05:54:13
1648	16	1	2027-01-01 05:54:13	2027-01-01 05:54:13
1649	16	2	2027-01-01 05:54:13	2027-01-01 05:54:13
1650	16	3	2027-01-01 05:54:13	2027-01-01 05:54:13
1651	16	4	2027-01-01 05:54:13	2027-01-01 05:54:13
1652	16	6	2027-01-01 05:54:13	2027-01-01 05:54:13
1653	16	8	2027-01-01 05:54:13	2027-01-01 05:54:13
1654	16	20	2027-01-01 05:54:13	2027-01-01 05:54:13
1655	16	25	2027-01-01 05:54:13	2027-01-01 05:54:13
1656	16	30	2027-01-01 05:54:13	2027-01-01 05:54:13
1657	16	35	2027-01-01 05:54:13	2027-01-01 05:54:13
1658	16	40	2027-01-01 05:54:13	2027-01-01 05:54:13
1659	16	45	2027-01-01 05:54:13	2027-01-01 05:54:13
1660	16	50	2027-01-01 05:54:13	2027-01-01 05:54:13
1661	16	55	2027-01-01 05:54:13	2027-01-01 05:54:13
1662	16	60	2027-01-01 05:54:13	2027-01-01 05:54:13
1663	16	65	2027-01-01 05:54:13	2027-01-01 05:54:13
1664	16	70	2027-01-01 05:54:13	2027-01-01 05:54:13
1665	16	82	2027-01-01 05:54:13	2027-01-01 05:54:13
1666	16	83	2027-01-01 05:54:13	2027-01-01 05:54:13
1667	16	84	2027-01-01 05:54:13	2027-01-01 05:54:13
1668	16	86	2027-01-01 05:54:13	2027-01-01 05:54:13
1669	16	88	2027-01-01 05:54:13	2027-01-01 05:54:13
1670	16	89	2027-01-01 05:54:13	2027-01-01 05:54:13
1671	16	91	2027-01-01 05:54:13	2027-01-01 05:54:13
1672	16	93	2027-01-01 05:54:13	2027-01-01 05:54:13
1673	16	94	2027-01-01 05:54:13	2027-01-01 05:54:13
1674	16	95	2027-01-01 05:54:13	2027-01-01 05:54:13
1675	16	97	2027-01-01 05:54:13	2027-01-01 05:54:13
1676	16	98	2027-01-01 05:54:13	2027-01-01 05:54:13
1677	16	99	2027-01-01 05:54:13	2027-01-01 05:54:13
1678	16	100	2027-01-01 05:54:13	2027-01-01 05:54:13
1679	16	102	2027-01-01 05:54:13	2027-01-01 05:54:13
1680	16	103	2027-01-01 05:54:13	2027-01-01 05:54:13
1681	16	104	2027-01-01 05:54:13	2027-01-01 05:54:13
1682	16	105	2027-01-01 05:54:13	2027-01-01 05:54:13
1683	16	108	2027-01-01 05:54:13	2027-01-01 05:54:13
1684	16	109	2027-01-01 05:54:13	2027-01-01 05:54:13
1685	16	110	2027-01-01 05:54:13	2027-01-01 05:54:13
1686	16	111	2027-01-01 05:54:13	2027-01-01 05:54:13
1687	16	113	2027-01-01 05:54:13	2027-01-01 05:54:13
1688	16	114	2027-01-01 05:54:13	2027-01-01 05:54:13
1689	16	115	2027-01-01 05:54:13	2027-01-01 05:54:13
1690	16	116	2027-01-01 05:54:13	2027-01-01 05:54:13
1691	16	118	2027-01-01 05:54:13	2027-01-01 05:54:13
1692	16	121	2027-01-01 05:54:13	2027-01-01 05:54:13
1693	16	122	2027-01-01 05:54:13	2027-01-01 05:54:13
1694	16	124	2027-01-01 05:54:13	2027-01-01 05:54:13
1695	16	125	2027-01-01 05:54:13	2027-01-01 05:54:13
1696	16	128	2027-01-01 05:54:13	2027-01-01 05:54:13
1697	16	130	2027-01-01 05:54:13	2027-01-01 05:54:13
1698	16	132	2027-01-01 05:54:13	2027-01-01 05:54:13
1699	16	133	2027-01-01 05:54:13	2027-01-01 05:54:13
1700	16	134	2027-01-01 05:54:13	2027-01-01 05:54:13
1701	16	136	2027-01-01 05:54:13	2027-01-01 05:54:13
1702	16	138	2027-01-01 05:54:13	2027-01-01 05:54:13
1703	16	139	2027-01-01 05:54:13	2027-01-01 05:54:13
1704	16	140	2027-01-01 05:54:13	2027-01-01 05:54:13
1705	16	142	2027-01-01 05:54:13	2027-01-01 05:54:13
1706	16	143	2027-01-01 05:54:13	2027-01-01 05:54:13
1707	16	144	2027-01-01 05:54:13	2027-01-01 05:54:13
1708	16	145	2027-01-01 05:54:13	2027-01-01 05:54:13
1709	16	147	2027-01-01 05:54:13	2027-01-01 05:54:13
1710	16	148	2027-01-01 05:54:13	2027-01-01 05:54:13
1711	16	149	2027-01-01 05:54:13	2027-01-01 05:54:13
1712	16	150	2027-01-01 05:54:13	2027-01-01 05:54:13
1713	16	152	2027-01-01 05:54:13	2027-01-01 05:54:13
1714	16	153	2027-01-01 05:54:13	2027-01-01 05:54:13
1715	16	154	2027-01-01 05:54:13	2027-01-01 05:54:13
1716	16	155	2027-01-01 05:54:13	2027-01-01 05:54:13
1717	16	156	2027-01-01 05:54:13	2027-01-01 05:54:13
1718	16	159	2027-01-01 05:54:13	2027-01-01 05:54:13
1719	16	160	2027-01-01 05:54:13	2027-01-01 05:54:13
1720	16	161	2027-01-01 05:54:13	2027-01-01 05:54:13
1721	16	163	2027-01-01 05:54:13	2027-01-01 05:54:13
1722	16	164	2027-01-01 05:54:13	2027-01-01 05:54:13
1723	16	165	2027-01-01 05:54:13	2027-01-01 05:54:13
1724	16	166	2027-01-01 05:54:13	2027-01-01 05:54:13
1725	16	167	2027-01-01 05:54:13	2027-01-01 05:54:13
1726	16	168	2027-01-01 05:54:13	2027-01-01 05:54:13
1727	16	169	2027-01-01 05:54:13	2027-01-01 05:54:13
1728	16	172	2027-01-01 05:54:13	2027-01-01 05:54:13
1729	16	173	2027-01-01 05:54:13	2027-01-01 05:54:13
1730	16	174	2027-01-01 05:54:13	2027-01-01 05:54:13
1731	16	176	2027-01-01 05:54:13	2027-01-01 05:54:13
1732	16	177	2027-01-01 05:54:13	2027-01-01 05:54:13
1733	16	179	2027-01-01 05:54:13	2027-01-01 05:54:13
1734	16	180	2027-01-01 05:54:13	2027-01-01 05:54:13
1735	16	182	2027-01-01 05:54:13	2027-01-01 05:54:13
1736	16	183	2027-01-01 05:54:13	2027-01-01 05:54:13
1737	16	184	2027-01-01 05:54:13	2027-01-01 05:54:13
1738	16	185	2027-01-01 05:54:13	2027-01-01 05:54:13
1739	16	187	2027-01-01 05:54:13	2027-01-01 05:54:13
1740	16	189	2027-01-01 05:54:13	2027-01-01 05:54:13
1741	16	190	2027-01-01 05:54:13	2027-01-01 05:54:13
1742	16	191	2027-01-01 05:54:13	2027-01-01 05:54:13
1743	16	195	2027-01-01 05:54:13	2027-01-01 05:54:13
1744	16	196	2027-01-01 05:54:13	2027-01-01 05:54:13
1745	16	197	2027-01-01 05:54:13	2027-01-01 05:54:13
1746	16	198	2027-01-01 05:54:13	2027-01-01 05:54:13
1747	16	199	2027-01-01 05:54:13	2027-01-01 05:54:13
1748	16	201	2027-01-01 05:54:13	2027-01-01 05:54:13
1749	16	202	2027-01-01 05:54:13	2027-01-01 05:54:13
1750	16	203	2027-01-01 05:54:13	2027-01-01 05:54:13
1751	16	206	2027-01-01 05:54:13	2027-01-01 05:54:13
1752	16	207	2027-01-01 05:54:13	2027-01-01 05:54:13
1753	16	208	2027-01-01 05:54:13	2027-01-01 05:54:13
1754	16	210	2027-01-01 05:54:13	2027-01-01 05:54:13
1755	16	211	2027-01-01 05:54:13	2027-01-01 05:54:13
1756	16	212	2027-01-01 05:54:13	2027-01-01 05:54:13
1757	16	215	2027-01-01 05:54:13	2027-01-01 05:54:13
1758	16	216	2027-01-01 05:54:13	2027-01-01 05:54:13
1759	16	217	2027-01-01 05:54:13	2027-01-01 05:54:13
1760	16	221	2027-01-01 05:54:13	2027-01-01 05:54:13
1761	16	222	2027-01-01 05:54:13	2027-01-01 05:54:13
1762	16	223	2027-01-01 05:54:13	2027-01-01 05:54:13
1763	16	225	2027-01-01 05:54:13	2027-01-01 05:54:13
1764	16	226	2027-01-01 05:54:13	2027-01-01 05:54:13
1765	16	227	2027-01-01 05:54:13	2027-01-01 05:54:13
1766	16	228	2027-01-01 05:54:13	2027-01-01 05:54:13
1767	16	230	2027-01-01 05:54:13	2027-01-01 05:54:13
1768	16	231	2027-01-01 05:54:13	2027-01-01 05:54:13
1769	16	232	2027-01-01 05:54:13	2027-01-01 05:54:13
1770	16	234	2027-01-01 05:54:13	2027-01-01 05:54:13
1771	16	235	2027-01-01 05:54:13	2027-01-01 05:54:13
1772	16	236	2027-01-01 05:54:13	2027-01-01 05:54:13
1773	16	242	2027-01-01 05:54:13	2027-01-01 05:54:13
1774	16	243	2027-01-01 05:54:13	2027-01-01 05:54:13
1775	16	244	2027-01-01 05:54:13	2027-01-01 05:54:13
1776	16	246	2027-01-01 05:54:13	2027-01-01 05:54:13
1777	16	247	2027-01-01 05:54:13	2027-01-01 05:54:13
1778	16	248	2027-01-01 05:54:13	2027-01-01 05:54:13
1779	16	250	2027-01-01 05:54:13	2027-01-01 05:54:13
1780	16	251	2027-01-01 05:54:13	2027-01-01 05:54:13
1781	16	252	2027-01-01 05:54:13	2027-01-01 05:54:13
1782	16	255	2027-01-01 05:54:13	2027-01-01 05:54:13
1783	16	256	2027-01-01 05:54:13	2027-01-01 05:54:13
1784	16	257	2027-01-01 05:54:13	2027-01-01 05:54:13
1785	16	258	2027-01-01 05:54:13	2027-01-01 05:54:13
1786	16	260	2027-01-01 05:54:13	2027-01-01 05:54:13
1787	16	261	2027-01-01 05:54:13	2027-01-01 05:54:13
1788	16	262	2027-01-01 05:54:13	2027-01-01 05:54:13
1789	16	264	2027-01-01 05:54:13	2027-01-01 05:54:13
1790	16	265	2027-01-01 05:54:13	2027-01-01 05:54:13
1791	16	266	2027-01-01 05:54:13	2027-01-01 05:54:13
1792	16	269	2027-01-01 05:54:13	2027-01-01 05:54:13
1793	16	270	2027-01-01 05:54:13	2027-01-01 05:54:13
1794	16	271	2027-01-01 05:54:13	2027-01-01 05:54:13
1795	16	274	2027-01-01 05:54:13	2027-01-01 05:54:13
1796	16	275	2027-01-01 05:54:13	2027-01-01 05:54:13
1797	16	277	2027-01-01 05:54:13	2027-01-01 05:54:13
1798	16	278	2027-01-01 05:54:13	2027-01-01 05:54:13
1799	16	279	2027-01-01 05:54:13	2027-01-01 05:54:13
1800	16	281	2027-01-01 05:54:13	2027-01-01 05:54:13
1801	16	282	2027-01-01 05:54:13	2027-01-01 05:54:13
1802	16	283	2027-01-01 05:54:13	2027-01-01 05:54:13
1803	16	285	2027-01-01 05:54:13	2027-01-01 05:54:13
1804	16	286	2027-01-01 05:54:13	2027-01-01 05:54:13
1805	16	287	2027-01-01 05:54:13	2027-01-01 05:54:13
1806	16	289	2027-01-01 05:54:13	2027-01-01 05:54:13
1807	16	290	2027-01-01 05:54:13	2027-01-01 05:54:13
1808	16	291	2027-01-01 05:54:13	2027-01-01 05:54:13
1809	16	294	2027-01-01 05:54:13	2027-01-01 05:54:13
1810	16	295	2027-01-01 05:54:13	2027-01-01 05:54:13
1811	16	297	2027-01-01 05:54:13	2027-01-01 05:54:13
1812	16	300	2027-01-01 05:54:13	2027-01-01 05:54:13
1813	16	301	2027-01-01 05:54:13	2027-01-01 05:54:13
1814	16	302	2027-01-01 05:54:13	2027-01-01 05:54:13
1815	16	303	2027-01-01 05:54:13	2027-01-01 05:54:13
1816	16	304	2027-01-01 05:54:13	2027-01-01 05:54:13
1817	16	305	2027-01-01 05:54:13	2027-01-01 05:54:13
1818	16	306	2027-01-01 05:54:13	2027-01-01 05:54:13
1819	16	309	2027-01-01 05:54:13	2027-01-01 05:54:13
1820	16	310	2027-01-01 05:54:13	2027-01-01 05:54:13
1821	16	311	2027-01-01 05:54:13	2027-01-01 05:54:13
1822	16	314	2027-01-01 05:54:13	2027-01-01 05:54:13
1823	16	315	2027-01-01 05:54:13	2027-01-01 05:54:13
1824	16	316	2027-01-01 05:54:13	2027-01-01 05:54:13
1825	16	318	2027-01-01 05:54:13	2027-01-01 05:54:13
1826	16	319	2027-01-01 05:54:13	2027-01-01 05:54:13
1827	16	320	2027-01-01 05:54:13	2027-01-01 05:54:13
1828	16	322	2027-01-01 05:54:13	2027-01-01 05:54:13
1829	16	323	2027-01-01 05:54:13	2027-01-01 05:54:13
1830	16	324	2027-01-01 05:54:13	2027-01-01 05:54:13
1831	16	326	2027-01-01 05:54:13	2027-01-01 05:54:13
1832	16	327	2027-01-01 05:54:13	2027-01-01 05:54:13
1833	16	328	2027-01-01 05:54:13	2027-01-01 05:54:13
1834	16	329	2027-01-01 05:54:13	2027-01-01 05:54:13
1835	16	330	2027-01-01 05:54:13	2027-01-01 05:54:13
1836	16	331	2027-01-01 05:54:13	2027-01-01 05:54:13
1837	16	333	2027-01-01 05:54:13	2027-01-01 05:54:13
1838	16	334	2027-01-01 05:54:13	2027-01-01 05:54:13
1839	16	336	2027-01-01 05:54:13	2027-01-01 05:54:13
1840	16	337	2027-01-01 05:54:13	2027-01-01 05:54:13
1841	16	338	2027-01-01 05:54:13	2027-01-01 05:54:13
1842	16	340	2027-01-01 05:54:13	2027-01-01 05:54:13
1843	16	341	2027-01-01 05:54:13	2027-01-01 05:54:13
1844	16	343	2027-01-01 05:54:13	2027-01-01 05:54:13
1845	16	344	2027-01-01 05:54:13	2027-01-01 05:54:13
1846	16	345	2027-01-01 05:54:13	2027-01-01 05:54:13
1847	16	346	2027-01-01 05:54:13	2027-01-01 05:54:13
1848	16	347	2027-01-01 05:54:13	2027-01-01 05:54:13
1849	16	351	2027-01-01 05:54:13	2027-01-01 05:54:13
1850	16	352	2027-01-01 05:54:13	2027-01-01 05:54:13
1851	16	353	2027-01-01 05:54:13	2027-01-01 05:54:13
1852	16	355	2027-01-01 05:54:13	2027-01-01 05:54:13
1853	16	356	2027-01-01 05:54:13	2027-01-01 05:54:13
1854	16	357	2027-01-01 05:54:13	2027-01-01 05:54:13
1855	16	359	2027-01-01 05:54:13	2027-01-01 05:54:13
1856	16	360	2027-01-01 05:54:13	2027-01-01 05:54:13
1857	16	361	2027-01-01 05:54:13	2027-01-01 05:54:13
1858	16	363	2027-01-01 05:54:13	2027-01-01 05:54:13
1859	16	364	2027-01-01 05:54:13	2027-01-01 05:54:13
1860	16	365	2027-01-01 05:54:13	2027-01-01 05:54:13
1861	16	366	2027-01-01 05:54:13	2027-01-01 05:54:13
1862	16	368	2027-01-01 05:54:13	2027-01-01 05:54:13
1863	16	369	2027-01-01 05:54:13	2027-01-01 05:54:13
1864	16	370	2027-01-01 05:54:13	2027-01-01 05:54:13
1865	16	371	2027-01-01 05:54:13	2027-01-01 05:54:13
1866	16	373	2027-01-01 05:54:13	2027-01-01 05:54:13
1867	16	374	2027-01-01 05:54:13	2027-01-01 05:54:13
1868	16	375	2027-01-01 05:54:13	2027-01-01 05:54:13
1869	16	376	2027-01-01 05:54:13	2027-01-01 05:54:13
1870	16	381	2027-01-01 05:54:13	2027-01-01 05:54:13
1871	16	383	2027-01-01 05:54:13	2027-01-01 05:54:13
1872	16	386	2027-01-01 05:54:13	2027-01-01 05:54:13
1873	16	387	2027-01-01 05:54:13	2027-01-01 05:54:13
1874	16	388	2027-01-01 05:54:13	2027-01-01 05:54:13
1875	16	389	2027-01-01 05:54:13	2027-01-01 05:54:13
1876	16	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1877	16	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1878	16	429	2027-01-01 05:54:13	2027-01-01 05:54:13
1879	16	430	2027-01-01 05:54:13	2027-01-01 05:54:13
1880	16	431	2027-01-01 05:54:13	2027-01-01 05:54:13
1881	16	433	2027-01-01 05:54:13	2027-01-01 05:54:13
1882	16	435	2027-01-01 05:54:13	2027-01-01 05:54:13
1883	16	438	2027-01-01 05:54:13	2027-01-01 05:54:13
1884	1	2	2027-01-01 05:54:13	2027-01-01 05:54:13
1885	1	3	2027-01-01 05:54:13	2027-01-01 05:54:13
1886	1	4	2027-01-01 05:54:13	2027-01-01 05:54:13
1887	1	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1888	1	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1889	2	1	2027-01-01 05:54:13	2027-01-01 05:54:13
1890	2	4	2027-01-01 05:54:13	2027-01-01 05:54:13
1891	2	393	2027-01-01 05:54:13	2027-01-01 05:54:13
1892	2	394	2027-01-01 05:54:13	2027-01-01 05:54:13
1893	1	8	2027-01-01 05:54:13	2027-01-01 05:54:13
1894	12	8	2027-01-01 05:54:13	2027-01-01 05:54:13
1895	14	8	2027-01-01 05:54:13	2027-01-01 05:54:13
1896	1	1	2027-01-01 05:54:13	2027-01-01 05:54:13
1897	12	1	2027-01-01 05:54:13	2027-01-01 05:54:13
1898	1	194	2027-01-01 05:54:14	2027-01-01 05:54:14
1899	2	194	2027-01-01 05:54:14	2027-01-01 05:54:14
1900	2	9	2027-01-01 05:54:14	2027-01-01 05:54:14
1901	1	20	2027-01-01 05:54:14	2027-01-01 05:54:14
1902	1	21	2027-01-01 05:54:14	2027-01-01 05:54:14
1903	1	22	2027-01-01 05:54:14	2027-01-01 05:54:14
1904	1	24	2027-01-01 05:54:14	2027-01-01 05:54:14
1905	1	25	2027-01-01 05:54:14	2027-01-01 05:54:14
1906	1	27	2027-01-01 05:54:14	2027-01-01 05:54:14
1907	1	30	2027-01-01 05:54:14	2027-01-01 05:54:14
1908	1	32	2027-01-01 05:54:14	2027-01-01 05:54:14
1909	1	35	2027-01-01 05:54:14	2027-01-01 05:54:14
1910	1	37	2027-01-01 05:54:14	2027-01-01 05:54:14
1911	1	40	2027-01-01 05:54:14	2027-01-01 05:54:14
1912	1	42	2027-01-01 05:54:14	2027-01-01 05:54:14
1913	1	45	2027-01-01 05:54:14	2027-01-01 05:54:14
1914	1	47	2027-01-01 05:54:14	2027-01-01 05:54:14
1915	1	50	2027-01-01 05:54:14	2027-01-01 05:54:14
1916	1	52	2027-01-01 05:54:14	2027-01-01 05:54:14
1917	1	55	2027-01-01 05:54:14	2027-01-01 05:54:14
1918	1	57	2027-01-01 05:54:14	2027-01-01 05:54:14
1919	1	60	2027-01-01 05:54:14	2027-01-01 05:54:14
1920	1	62	2027-01-01 05:54:14	2027-01-01 05:54:14
1921	1	65	2027-01-01 05:54:14	2027-01-01 05:54:14
1922	1	67	2027-01-01 05:54:14	2027-01-01 05:54:14
1923	1	70	2027-01-01 05:54:14	2027-01-01 05:54:14
1924	1	72	2027-01-01 05:54:14	2027-01-01 05:54:14
1925	2	25	2027-01-01 05:54:14	2027-01-01 05:54:14
1926	2	26	2027-01-01 05:54:14	2027-01-01 05:54:14
1927	2	27	2027-01-01 05:54:14	2027-01-01 05:54:14
1928	2	29	2027-01-01 05:54:14	2027-01-01 05:54:14
1929	11	22	2027-01-01 05:54:14	2027-01-01 05:54:14
1930	11	27	2027-01-01 05:54:14	2027-01-01 05:54:14
1931	11	32	2027-01-01 05:54:14	2027-01-01 05:54:14
1932	11	37	2027-01-01 05:54:14	2027-01-01 05:54:14
1933	11	42	2027-01-01 05:54:14	2027-01-01 05:54:14
1934	11	47	2027-01-01 05:54:14	2027-01-01 05:54:14
1935	11	52	2027-01-01 05:54:14	2027-01-01 05:54:14
1936	11	57	2027-01-01 05:54:14	2027-01-01 05:54:14
1937	11	62	2027-01-01 05:54:14	2027-01-01 05:54:14
1938	11	67	2027-01-01 05:54:14	2027-01-01 05:54:14
1939	11	72	2027-01-01 05:54:14	2027-01-01 05:54:14
1940	12	20	2027-01-01 05:54:14	2027-01-01 05:54:14
1941	12	22	2027-01-01 05:54:14	2027-01-01 05:54:14
1942	12	25	2027-01-01 05:54:14	2027-01-01 05:54:14
1943	12	27	2027-01-01 05:54:14	2027-01-01 05:54:14
1944	12	30	2027-01-01 05:54:14	2027-01-01 05:54:14
1945	12	32	2027-01-01 05:54:14	2027-01-01 05:54:14
1946	12	35	2027-01-01 05:54:14	2027-01-01 05:54:14
1947	12	37	2027-01-01 05:54:14	2027-01-01 05:54:14
1948	12	40	2027-01-01 05:54:14	2027-01-01 05:54:14
1949	12	42	2027-01-01 05:54:14	2027-01-01 05:54:14
1950	12	45	2027-01-01 05:54:14	2027-01-01 05:54:14
1951	12	47	2027-01-01 05:54:14	2027-01-01 05:54:14
1952	12	50	2027-01-01 05:54:14	2027-01-01 05:54:14
1953	12	52	2027-01-01 05:54:14	2027-01-01 05:54:14
1954	12	55	2027-01-01 05:54:14	2027-01-01 05:54:14
1955	12	57	2027-01-01 05:54:14	2027-01-01 05:54:14
1956	12	60	2027-01-01 05:54:14	2027-01-01 05:54:14
1957	12	62	2027-01-01 05:54:14	2027-01-01 05:54:14
1958	12	65	2027-01-01 05:54:14	2027-01-01 05:54:14
1959	12	67	2027-01-01 05:54:14	2027-01-01 05:54:14
1960	12	70	2027-01-01 05:54:14	2027-01-01 05:54:14
1961	12	72	2027-01-01 05:54:14	2027-01-01 05:54:14
1962	13	22	2027-01-01 05:54:14	2027-01-01 05:54:14
1963	13	27	2027-01-01 05:54:14	2027-01-01 05:54:14
1964	13	32	2027-01-01 05:54:14	2027-01-01 05:54:14
1965	13	37	2027-01-01 05:54:14	2027-01-01 05:54:14
1966	13	42	2027-01-01 05:54:14	2027-01-01 05:54:14
1967	13	47	2027-01-01 05:54:14	2027-01-01 05:54:14
1968	13	52	2027-01-01 05:54:14	2027-01-01 05:54:14
1969	13	57	2027-01-01 05:54:14	2027-01-01 05:54:14
1970	13	62	2027-01-01 05:54:14	2027-01-01 05:54:14
1971	13	67	2027-01-01 05:54:14	2027-01-01 05:54:14
1972	13	72	2027-01-01 05:54:14	2027-01-01 05:54:14
1973	14	20	2027-01-01 05:54:14	2027-01-01 05:54:14
1974	14	22	2027-01-01 05:54:14	2027-01-01 05:54:14
1975	14	25	2027-01-01 05:54:14	2027-01-01 05:54:14
1976	14	27	2027-01-01 05:54:14	2027-01-01 05:54:14
1977	14	30	2027-01-01 05:54:14	2027-01-01 05:54:14
1978	14	32	2027-01-01 05:54:14	2027-01-01 05:54:14
1979	14	35	2027-01-01 05:54:14	2027-01-01 05:54:14
1980	14	37	2027-01-01 05:54:14	2027-01-01 05:54:14
1981	14	40	2027-01-01 05:54:14	2027-01-01 05:54:14
1982	14	42	2027-01-01 05:54:14	2027-01-01 05:54:14
1983	14	45	2027-01-01 05:54:14	2027-01-01 05:54:14
1984	14	47	2027-01-01 05:54:14	2027-01-01 05:54:14
1985	14	50	2027-01-01 05:54:14	2027-01-01 05:54:14
1986	14	52	2027-01-01 05:54:14	2027-01-01 05:54:14
1987	14	55	2027-01-01 05:54:14	2027-01-01 05:54:14
1988	14	57	2027-01-01 05:54:14	2027-01-01 05:54:14
1989	14	60	2027-01-01 05:54:14	2027-01-01 05:54:14
1990	14	62	2027-01-01 05:54:14	2027-01-01 05:54:14
1991	14	65	2027-01-01 05:54:14	2027-01-01 05:54:14
1992	14	67	2027-01-01 05:54:14	2027-01-01 05:54:14
1993	14	70	2027-01-01 05:54:14	2027-01-01 05:54:14
1994	14	72	2027-01-01 05:54:14	2027-01-01 05:54:14
1995	15	20	2027-01-01 05:54:14	2027-01-01 05:54:14
1996	15	22	2027-01-01 05:54:14	2027-01-01 05:54:14
1997	15	25	2027-01-01 05:54:14	2027-01-01 05:54:14
1998	15	27	2027-01-01 05:54:14	2027-01-01 05:54:14
1999	15	30	2027-01-01 05:54:14	2027-01-01 05:54:14
2000	15	32	2027-01-01 05:54:14	2027-01-01 05:54:14
2001	15	35	2027-01-01 05:54:14	2027-01-01 05:54:14
2002	15	37	2027-01-01 05:54:14	2027-01-01 05:54:14
2003	15	40	2027-01-01 05:54:14	2027-01-01 05:54:14
2004	15	42	2027-01-01 05:54:14	2027-01-01 05:54:14
2005	15	45	2027-01-01 05:54:14	2027-01-01 05:54:14
2006	15	47	2027-01-01 05:54:14	2027-01-01 05:54:14
2007	15	50	2027-01-01 05:54:14	2027-01-01 05:54:14
2008	15	52	2027-01-01 05:54:14	2027-01-01 05:54:14
2009	15	55	2027-01-01 05:54:14	2027-01-01 05:54:14
2010	15	57	2027-01-01 05:54:14	2027-01-01 05:54:14
2011	15	60	2027-01-01 05:54:14	2027-01-01 05:54:14
2012	15	62	2027-01-01 05:54:14	2027-01-01 05:54:14
2013	15	65	2027-01-01 05:54:14	2027-01-01 05:54:14
2014	15	67	2027-01-01 05:54:14	2027-01-01 05:54:14
2015	15	70	2027-01-01 05:54:14	2027-01-01 05:54:14
2016	15	72	2027-01-01 05:54:14	2027-01-01 05:54:14
2017	16	22	2027-01-01 05:54:14	2027-01-01 05:54:14
2018	16	27	2027-01-01 05:54:14	2027-01-01 05:54:14
2019	16	32	2027-01-01 05:54:14	2027-01-01 05:54:14
2020	16	37	2027-01-01 05:54:14	2027-01-01 05:54:14
2021	16	42	2027-01-01 05:54:14	2027-01-01 05:54:14
2022	16	47	2027-01-01 05:54:14	2027-01-01 05:54:14
2023	16	52	2027-01-01 05:54:14	2027-01-01 05:54:14
2024	16	57	2027-01-01 05:54:14	2027-01-01 05:54:14
2025	16	62	2027-01-01 05:54:14	2027-01-01 05:54:14
2026	16	67	2027-01-01 05:54:14	2027-01-01 05:54:14
2027	16	72	2027-01-01 05:54:14	2027-01-01 05:54:14
\.

COPY public.roles (id, name, name_ar, slug, description, description_ar, is_system, is_active, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
1	Moderator	مشرف العملاء المحتملين	moderator	Receives and qualifies leads only.	يستقبل العملاء المحتملين ويؤهلهم فقط.	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
2	Sales	مبيعات	sales	Follows up assigned clients only.	يتابع العملاء المسندين إليه فقط.	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
3	Site Engineer	مهندس موقع	site_engineer	\N	\N	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
4	Technical Office	مكتب فني	technical_office	\N	\N	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
5	Accountant	محاسب	accountant	\N	\N	f	t	2027-01-01 05:54:08	2027-01-01 05:54:08	\N	\N
6	Owner Secretary	سكرتيرة المالك	owner_secretary	\N	\N	f	t	2027-01-01 05:54:09	2027-01-01 05:54:09	\N	\N
7	3D Designer	مصمم 3D	designer_3d	\N	\N	f	t	2027-01-01 05:54:09	2027-01-01 05:54:09	\N	\N
8	2D Designer	مصمم 2D	designer_2d	\N	\N	f	t	2027-01-01 05:54:09	2027-01-01 05:54:09	\N	\N
9	Super Administrator	مدير عام	superadmin	Full system access — all permission types (canonical top role).	صلاحيات كاملة على النظام بكل أنواعها (الدور الأساسي الأعلى).	t	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N
10	Administrator	مدير	admin	Administrative access to manage system	وصول إداري لإدارة النظام	t	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N
11	Manager	مدير وحدة	manager	Operational manager — same permission bundle as staff (legacy slug).	مدير تشغيلي — نفس حزمة صلاحيات الموظف الإداري (معرّف قديم).	f	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N
12	Branch Manager	مدير فرع	branch_manager	Manages clients and employees for their branch only (requires branch_id on user).	إدارة بيانات العملاء والموظفين للفرع التابع له فقط (يُربَط حسابه بفرع).	t	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N
13	Staff	موظف	staff	Staff member with limited administrative access	عضو موظف مع وصول إداري محدود	f	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N
14	Employee	موظف	employee	Portal employee: assigned work, HR self-service, read-only awards list, no finance admin.	موظف: مشاريعه ومهامه ومهام HR الذاتية؛ عرض الجوائز للجميع دون تعديل؛ لا إدارة مالية عامة.	f	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N
15	Client	عميل	client	Portal client: own accounts, files, tasks (view), invoices, settlements, complaints.	عميل: حساباته ومشاريعه ومهامه (عرض) وفواتيره وتسوياته وشكاويه حسب ربط الأدمن.	f	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N
16	Partner	شريك	partner	Business partner with shared access	شريك تجاري مع وصول مشترك	f	t	2027-01-01 05:54:13	2027-01-01 05:54:13	\N	\N
\.

COPY public.salaries (id, user_id, year, month, base_salary, bonuses, deductions, overtime, net_salary, status, payment_date, notes, processed_by, created_at, updated_at, fiscal_period_id, breakdown, tenant_id, payment_method, bank_account_id, employer_insurance) FROM stdin;
\.

COPY public.salary_adjustment_requests (id, tenant_id, user_id, created_by, type, amount, month, year, reason, status, manager_approved_by, manager_approved_at, approved_by, approved_at, rejection_reason, created_at, updated_at, group_id, original_month, original_year) FROM stdin;
\.

COPY public.salary_advance_postponements (id, salary_advance_request_id, month, year, created_by, created_at, updated_at, status, reason, rejection_reason, decided_by, decided_at) FROM stdin;
\.

COPY public.salary_advance_requests (id, user_id, amount, reason, repayment_type, installment_months, monthly_deduction, expected_repayment_date, status, hr_notes, admin_notes, hr_reviewed_by, hr_reviewed_at, admin_reviewed_by, admin_reviewed_at, rejection_reason, disbursement_date, remaining_balance, attachment, created_at, updated_at, deleted_at, tenant_id, payment_method, bank_account_id, repayment_start_date) FROM stdin;
\.

COPY public.sessions (id, user_id, ip_address, user_agent, payload, last_activity) FROM stdin;
\.

COPY public.settlement_entries (id, client_file_id, entry_date, description, fees, charges, payment, notes, created_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.shifts (id, name, name_ar, shift_type, start_time, end_time, duration_minutes, break_start_time, break_end_time, break_duration_minutes, working_days, color, description, is_active, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.short_leave_requests (id, user_id, date, start_time, end_time, duration_minutes, type, reason, status, hr_notes, admin_notes, hr_reviewed_by, hr_reviewed_at, admin_reviewed_by, admin_reviewed_at, rejection_reason, attachment, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.site_contact_infos (id, type, label, value, value_extra, sort_order, is_active, created_at, updated_at, slug, locality, governorate, telephone) FROM stdin;
\.

COPY public.site_services (id, title, slug, description, icon, category, sort_order, is_active, created_at, updated_at, meta_title, meta_description) FROM stdin;
\.

COPY public.stock_count_lines (id, stock_count_id, item_id, system_qty, counted_qty) FROM stdin;
\.

COPY public.stock_counts (id, tenant_id, warehouse_id, count_date, status, notes, created_by, approved_by, approved_at, created_at, updated_at) FROM stdin;
\.

COPY public.stock_movements (id, tenant_id, warehouse_id, item_id, type, quantity, previous_quantity, new_quantity, from_warehouse_id, to_warehouse_id, reference_type, reference_id, user_id, notes, movement_date, created_at, updated_at, number, client_id, reserved_consumed, cost_center, project_id, cost_center_id) FROM stdin;
\.

COPY public.supplier_invoices (id, tenant_id, supplier_id, invoice_number, invoice_date, due_date, supply_order_id, project_id, account_id, subtotal, tax_amount, notes, created_by, created_at, updated_at, deleted_at, cost_center_id) FROM stdin;
\.

COPY public.supplier_payments (id, tenant_id, supplier_id, amount, payment_date, payment_method, bank_account_id, notes, created_by, created_at, updated_at, is_advance, project_id, cost_center_id) FROM stdin;
\.

COPY public.suppliers (id, tenant_id, name, phone, email, contact_person, category, address, notes, status, created_at, updated_at, deleted_at, kind, tax_number, commercial_register) FROM stdin;
\.

COPY public.supply_orders (id, tenant_id, client_id, number, status, requested_by, requested_at, received_at, created_at, updated_at, supplier_id, notes, project_id) FROM stdin;
\.

COPY public.system_settings (id, reset_file_numbering_per_branch, created_at, updated_at, auto_create_project_from_contract) FROM stdin;
1	f	2027-01-01 05:54:08	2027-01-01 05:54:08	f
\.

COPY public.tags (id, name, color, icon, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.task_activities (id, task_id, user_id, action, field_name, old_value, new_value, description, created_at, tenant_id) FROM stdin;
\.

COPY public.task_attachments (id, task_id, filename, original_filename, file_path, file_size, mime_type, uploaded_by, created_at, updated_at, view_count, is_completed, tenant_id) FROM stdin;
\.

COPY public.task_comment_attachments (id, task_comment_id, file_path, original_filename, mime_type, file_size, type, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.task_comments (id, task_id, user_id, content, is_edited, created_at, updated_at, type, read_at, location_lat, location_lng, location_label, tenant_id) FROM stdin;
\.

COPY public.task_dependencies (id, task_id, depends_on_task_id, created_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.task_subtask_attachments (id, task_subtask_id, filename, original_filename, file_path, file_size, mime_type, uploaded_by, view_count, created_at, updated_at) FROM stdin;
\.

COPY public.task_subtasks (id, task_id, title, government_entity, city, is_completed, assigned_to, order_index, created_by, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.task_tag (id, task_id, tag_id, created_at, updated_at) FROM stdin;
\.

COPY public.tasks (id, name, description, government_entity, city, project_id, assigned_to, priority, status, progress, start_date, due_date, completed_at, created_by, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.tenant_role_work_counters (id, tenant_id, role_key, projects_total, projects_planning, projects_in_progress, projects_on_hold, projects_completed, projects_cancelled, tasks_total, tasks_todo, tasks_in_progress, tasks_review, tasks_completed, tasks_cancelled, contracts_total, contracts_draft, contracts_active, contracts_completed, contracts_cancelled, contracts_expired, contracts_active_value_sum, created_at, updated_at) FROM stdin;
\.

COPY public.tenant_work_counters (id, tenant_id, projects_total, projects_planning, projects_in_progress, projects_on_hold, projects_completed, projects_cancelled, tasks_total, tasks_todo, tasks_in_progress, tasks_review, tasks_completed, tasks_cancelled, contracts_total, contracts_draft, contracts_active, contracts_completed, contracts_cancelled, contracts_expired, contracts_active_value_sum, reconcile_version, reconciled_at, created_at, updated_at) FROM stdin;
\.

COPY public.tenants (id, name, slug, domain, email, phone, address, logo, timezone, locale, settings, status, trial_ends_at, created_at, updated_at) FROM stdin;
1	TEMPLATE	default	\N	\N	\N	\N	\N	Africa/Cairo	ar	\N	active	\N	2027-01-01 05:54:07	2027-01-01 05:54:13
\.

COPY public.ticket_messages (id, ticket_id, user_id, message, is_internal, attachments, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.tickets (id, ticket_number, subject, description, requester_id, assigned_to, client_id, status, priority, type, category, last_response_at, resolved_at, closed_at, resolution_notes, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.timesheets (id, user_id, project_id, task_id, date, start_time, end_time, hours, description, status, approved_by, approved_at, created_at, updated_at, deleted_at, progress_percentage, due_date, is_delayed, delay_notes, tenant_id, attendance_log_id) FROM stdin;
\.

COPY public.training_courses (id, tenant_id, title, provider, description, starts_on, ends_on, cost_per_person, status, created_at, updated_at, deleted_at) FROM stdin;
\.

COPY public.training_nominations (id, tenant_id, training_course_id, user_id, nominated_by, status, decided_by, decided_at, rejection_reason, expense_id, created_at, updated_at) FROM stdin;
\.

COPY public.trip_section_fields (id, trip_section_id, key, value, "order", created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.trip_sections (id, trip_id, name, "order", created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.trips (id, vehicle_id, trip_name, description, trip_date, start_time, end_time, duration_minutes, origin, destination, distance_km, cost, driver_type, driver_id, external_driver_name, external_driver_phone, external_driver_id_number, notes, created_by, created_at, updated_at, deleted_at, tenant_id, payment_method, bank_account_id, project_id) FROM stdin;
\.

COPY public.user_invites (id, email, token_hash, expires_at, created_by, used_at, tenant_id, created_at, updated_at) FROM stdin;
\.

COPY public.user_permission_overrides (id, user_id, permission_id, granted, created_at, updated_at, tenant_id) FROM stdin;
\.

COPY public.user_role (id, user_id, role_id, assigned_at, assigned_by, created_at, updated_at) FROM stdin;
\.

COPY public.user_security_events (id, user_id, session_id, event_type, ip_address, user_agent, device_label, location_summary, meta, created_at, updated_at) FROM stdin;
\.

COPY public.user_security_profiles (id, user_id, last_login_ip, last_login_country, last_user_agent_hash, last_lat, last_lng, last_login_at, created_at, updated_at) FROM stdin;
\.

COPY public.user_sessions (id, user_id, personal_access_token_id, laravel_session_id, device_info, ip_address, user_agent, expires_at, last_seen_at, created_at, updated_at) FROM stdin;
\.

COPY public.user_work_site (user_id, work_site_id) FROM stdin;
\.

COPY public.users (id, name, first_name, last_name, email, email_verified_at, password, role, department_id, designation_id, employee_code, phone, date_of_birth, gender, joining_date, employment_type, salary, status, address, city, postal_code, emergency_contact_name, emergency_contact_phone, profile_picture, permissions, last_activity_at, remember_token, created_at, updated_at, deleted_at, two_factor_secret, two_factor_recovery_codes, two_factor_confirmed_at, termination_date, branch_id, tenant_id, notify_project_chat, notification_preferences, payroll_mode, payroll_schema_id, payroll_custom_json, portal_password_recoverable, must_change_password, areas, default_cost_center_id, portal_client_id, manager_id, work_site_id, project_cost_basis, pay_type, marital_status, experience_years, social_insured, social_insurance_number, social_insurable_wage, social_insurance_start_date, medical_insured, medical_card_number, medical_plan_id, medical_insurance_start_date) FROM stdin;
\.

COPY public.vehicles (id, name, plate_number, type, brand, model, year, color, source_type, asset_id, rental_company, rental_contact, rental_cost, status, notes, created_at, updated_at, deleted_at, tenant_id) FROM stdin;
\.

COPY public.voucher_attachments (id, voucher_id, original_filename, file_path, file_size, uploaded_by, created_at, updated_at) FROM stdin;
\.

COPY public.voucher_counters (type, last) FROM stdin;
receipt	0
payment	0
\.

COPY public.vouchers (id, tenant_id, type, number, book_number, source_type, source_id, created_at, updated_at) FROM stdin;
\.

COPY public.warehouses (id, tenant_id, name, code, location, description, is_active, created_at, updated_at, deleted_at, type, client_id, capacity, project_id) FROM stdin;
\.

COPY public.work_sites (id, tenant_id, name, lat, lng, radius, created_at, updated_at, project_id, deleted_at) FROM stdin;
\.

COPY public.workflow_stages (id, tenant_id, key, name, role, "position", active, created_at, updated_at, merged_into, icon, department, config, client_id) FROM stdin;
\.

SELECT pg_catalog.setval('public.account_analyses_id_seq', 1, false);

SELECT pg_catalog.setval('public.account_balances_id_seq', 1, false);

SELECT pg_catalog.setval('public.ai_brain_alerts_id_seq', 1, false);

SELECT pg_catalog.setval('public.api_refresh_tokens_id_seq', 1, false);

SELECT pg_catalog.setval('public.appreciations_id_seq', 1, false);

SELECT pg_catalog.setval('public.article_leads_id_seq', 1, false);

SELECT pg_catalog.setval('public.asset_additions_id_seq', 1, false);

SELECT pg_catalog.setval('public.asset_custody_logs_id_seq', 1, false);

SELECT pg_catalog.setval('public.asset_depreciations_id_seq', 1, false);

SELECT pg_catalog.setval('public.assets_id_seq', 1, false);

SELECT pg_catalog.setval('public.attendance_logs_id_seq', 1, false);

SELECT pg_catalog.setval('public.attendance_requests_id_seq', 1, false);

SELECT pg_catalog.setval('public.attendances_id_seq', 1, false);

SELECT pg_catalog.setval('public.audit_logs_id_seq', 1, false);

SELECT pg_catalog.setval('public.auth_audit_logs_id_seq', 1, false);

SELECT pg_catalog.setval('public.autonomous_system_alerts_id_seq', 1, false);

SELECT pg_catalog.setval('public.autonomous_system_config_id_seq', 1, false);

SELECT pg_catalog.setval('public.autonomous_system_insights_id_seq', 1, false);

SELECT pg_catalog.setval('public.autonomous_system_metrics_id_seq', 1, false);

SELECT pg_catalog.setval('public.autonomous_system_repair_logs_id_seq', 1, false);

SELECT pg_catalog.setval('public.award_types_id_seq', 4, true);

SELECT pg_catalog.setval('public.bank_accounts_id_seq', 1, false);

SELECT pg_catalog.setval('public.bank_instrument_movements_id_seq', 1, false);

SELECT pg_catalog.setval('public.bank_instruments_id_seq', 1, false);

SELECT pg_catalog.setval('public.bank_statement_lines_id_seq', 1, false);

SELECT pg_catalog.setval('public.blog_section_settings_id_seq', 1, false);

SELECT pg_catalog.setval('public.branches_id_seq', 1, false);

SELECT pg_catalog.setval('public.budgets_id_seq', 1, false);

SELECT pg_catalog.setval('public.calendar_events_id_seq', 1, false);

SELECT pg_catalog.setval('public.cash_transfers_id_seq', 1, false);

SELECT pg_catalog.setval('public.chart_of_accounts_id_seq', 13, true);

SELECT pg_catalog.setval('public.cheques_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_activities_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_assignments_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_boq_items_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_boqs_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_documents_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_file_invoice_payments_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_file_invoices_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_files_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_journey_stages_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_material_returns_id_seq', 1, false);

SELECT pg_catalog.setval('public.client_materials_id_seq', 1, false);

SELECT pg_catalog.setval('public.clients_id_seq', 1, false);

SELECT pg_catalog.setval('public.contract_attachments_id_seq', 1, false);

SELECT pg_catalog.setval('public.contract_payment_schedules_id_seq', 1, false);

SELECT pg_catalog.setval('public.contracts_id_seq', 1, false);

SELECT pg_catalog.setval('public.cost_centers_id_seq', 1, false);

SELECT pg_catalog.setval('public.credit_notes_id_seq', 1, false);

SELECT pg_catalog.setval('public.crm_auto_assignments_id_seq', 1, false);

SELECT pg_catalog.setval('public.crm_options_id_seq', 66, true);

SELECT pg_catalog.setval('public.crm_teams_id_seq', 1, false);

SELECT pg_catalog.setval('public.currencies_id_seq', 1, false);

SELECT pg_catalog.setval('public.custodies_id_seq', 1, false);

SELECT pg_catalog.setval('public.custody_documents_id_seq', 1, false);

SELECT pg_catalog.setval('public.custody_expenses_id_seq', 1, false);

SELECT pg_catalog.setval('public.custody_renewals_id_seq', 1, false);

SELECT pg_catalog.setval('public.daily_work_sites_id_seq', 1, false);

SELECT pg_catalog.setval('public.damage_records_id_seq', 1, false);

SELECT pg_catalog.setval('public.dashboard_daily_metrics_id_seq', 1, false);

SELECT pg_catalog.setval('public.dashboard_daily_rollups_id_seq', 1, false);

SELECT pg_catalog.setval('public.dashboard_event_feed_id_seq', 1, false);

SELECT pg_catalog.setval('public.dashboard_snapshots_id_seq', 1, false);

SELECT pg_catalog.setval('public.dashboard_summary_cache_id_seq', 1, false);

SELECT pg_catalog.setval('public.dashboard_user_work_counters_id_seq', 1, false);

SELECT pg_catalog.setval('public.deals_id_seq', 1, false);

SELECT pg_catalog.setval('public.departments_id_seq', 1, false);

SELECT pg_catalog.setval('public.designations_id_seq', 6, true);

SELECT pg_catalog.setval('public.employee_documents_id_seq', 1, false);

SELECT pg_catalog.setval('public.employee_performance_id_seq', 1, false);

SELECT pg_catalog.setval('public.employee_shifts_id_seq', 1, false);

SELECT pg_catalog.setval('public.erp_brain_alerts_id_seq', 1, false);

SELECT pg_catalog.setval('public.erp_brain_audit_runs_id_seq', 1, false);

SELECT pg_catalog.setval('public.erp_brain_health_snapshots_id_seq', 1, false);

SELECT pg_catalog.setval('public.estimates_id_seq', 1, false);

SELECT pg_catalog.setval('public.expenses_id_seq', 1, false);

SELECT pg_catalog.setval('public.failed_jobs_id_seq', 1, false);

SELECT pg_catalog.setval('public.fiscal_periods_id_seq', 1, false);

SELECT pg_catalog.setval('public.forgot_password_requests_id_seq', 1, false);

SELECT pg_catalog.setval('public.government_invoices_id_seq', 1, false);

SELECT pg_catalog.setval('public.inventory_items_id_seq', 1, false);

SELECT pg_catalog.setval('public.inventory_transactions_id_seq', 1, false);

SELECT pg_catalog.setval('public.invoice_attachments_id_seq', 1, false);

SELECT pg_catalog.setval('public.invoices_id_seq', 1, false);

SELECT pg_catalog.setval('public.job_applicant_status_logs_id_seq', 1, false);

SELECT pg_catalog.setval('public.job_applicants_id_seq', 1, false);

SELECT pg_catalog.setval('public.job_openings_id_seq', 1, false);

SELECT pg_catalog.setval('public.jobs_id_seq', 1, false);

SELECT pg_catalog.setval('public.journal_entries_id_seq', 1, false);

SELECT pg_catalog.setval('public.journal_entry_lines_id_seq', 1, false);

SELECT pg_catalog.setval('public.kpi_measurements_id_seq', 1, false);

SELECT pg_catalog.setval('public.kpi_periods_id_seq', 1, false);

SELECT pg_catalog.setval('public.kpi_tasks_id_seq', 1, false);

SELECT pg_catalog.setval('public.kpis_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_about_settings_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_contacts_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_feature_items_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_footer_settings_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_process_steps_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_stat_section_settings_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_stats_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_trust_settings_id_seq', 1, false);

SELECT pg_catalog.setval('public.landing_trusted_partners_id_seq', 1, false);

SELECT pg_catalog.setval('public.lead_pipelines_id_seq', 1, true);

SELECT pg_catalog.setval('public.lead_statuses_id_seq', 15, true);

SELECT pg_catalog.setval('public.lead_sub_statuses_id_seq', 1, false);

SELECT pg_catalog.setval('public.leave_balances_id_seq', 1, false);

SELECT pg_catalog.setval('public.leave_types_id_seq', 4, true);

SELECT pg_catalog.setval('public.leaves_id_seq', 1, false);

SELECT pg_catalog.setval('public.liabilities_id_seq', 1, false);

SELECT pg_catalog.setval('public.liability_payments_id_seq', 1, false);

SELECT pg_catalog.setval('public.medical_insurance_plans_id_seq', 1, false);

SELECT pg_catalog.setval('public.migrations_id_seq', 398, true);

SELECT pg_catalog.setval('public.module_settings_id_seq', 1, false);

SELECT pg_catalog.setval('public.observability_error_logs_id_seq', 1, false);

SELECT pg_catalog.setval('public.observability_metrics_snapshots_id_seq', 1, false);

SELECT pg_catalog.setval('public.observability_system_alerts_id_seq', 1, false);

SELECT pg_catalog.setval('public.overtime_requests_id_seq', 1, false);

SELECT pg_catalog.setval('public.payments_id_seq', 1, false);

SELECT pg_catalog.setval('public.payroll_schema_id_seq', 1, true);

SELECT pg_catalog.setval('public.penalties_id_seq', 1, false);

SELECT pg_catalog.setval('public.penalty_types_id_seq', 4, true);

SELECT pg_catalog.setval('public.permission_requests_id_seq', 1, false);

SELECT pg_catalog.setval('public.permissions_id_seq', 442, true);

SELECT pg_catalog.setval('public.personal_access_tokens_id_seq', 1, false);

SELECT pg_catalog.setval('public.petty_cashes_id_seq', 1, false);

SELECT pg_catalog.setval('public.platform_brands_id_seq', 1, false);

SELECT pg_catalog.setval('public.price_quotes_id_seq', 1, false);

SELECT pg_catalog.setval('public.progress_claims_id_seq', 1, false);

SELECT pg_catalog.setval('public.project_attachments_id_seq', 1, false);

SELECT pg_catalog.setval('public.project_boqs_id_seq', 1, false);

SELECT pg_catalog.setval('public.project_chat_messages_id_seq', 1, false);

SELECT pg_catalog.setval('public.project_chat_participant_states_id_seq', 1, false);

SELECT pg_catalog.setval('public.project_design_stages_id_seq', 1, false);

SELECT pg_catalog.setval('public.project_user_id_seq', 1, false);

SELECT pg_catalog.setval('public.projects_id_seq', 1, false);

SELECT pg_catalog.setval('public.proposals_id_seq', 1, false);

SELECT pg_catalog.setval('public.push_subscriptions_id_seq', 1, false);

SELECT pg_catalog.setval('public.qr_codes_id_seq', 1, false);

SELECT pg_catalog.setval('public.reconciliations_id_seq', 1, false);

SELECT pg_catalog.setval('public.request_approvals_id_seq', 1, false);

SELECT pg_catalog.setval('public.resource_articles_id_seq', 1, false);

SELECT pg_catalog.setval('public.roadmap_milestones_id_seq', 1, false);

SELECT pg_catalog.setval('public.roadmap_phases_id_seq', 1, false);

SELECT pg_catalog.setval('public.roadmap_task_assignees_id_seq', 1, false);

SELECT pg_catalog.setval('public.roadmap_tasks_id_seq', 1, false);

SELECT pg_catalog.setval('public.roadmaps_id_seq', 1, false);

SELECT pg_catalog.setval('public.role_permission_id_seq', 2027, true);

SELECT pg_catalog.setval('public.roles_id_seq', 16, true);

SELECT pg_catalog.setval('public.salaries_id_seq', 1, false);

SELECT pg_catalog.setval('public.salary_adjustment_requests_id_seq', 1, false);

SELECT pg_catalog.setval('public.salary_advance_postponements_id_seq', 1, false);

SELECT pg_catalog.setval('public.salary_advance_requests_id_seq', 1, false);

SELECT pg_catalog.setval('public.settlement_entries_id_seq', 1, false);

SELECT pg_catalog.setval('public.shifts_id_seq', 1, false);

SELECT pg_catalog.setval('public.short_leave_requests_id_seq', 1, false);

SELECT pg_catalog.setval('public.site_contact_infos_id_seq', 1, false);

SELECT pg_catalog.setval('public.site_services_id_seq', 1, false);

SELECT pg_catalog.setval('public.stock_count_lines_id_seq', 1, false);

SELECT pg_catalog.setval('public.stock_counts_id_seq', 1, false);

SELECT pg_catalog.setval('public.stock_movements_id_seq', 1, false);

SELECT pg_catalog.setval('public.supplier_invoices_id_seq', 1, false);

SELECT pg_catalog.setval('public.supplier_payments_id_seq', 1, false);

SELECT pg_catalog.setval('public.suppliers_id_seq', 1, false);

SELECT pg_catalog.setval('public.supply_orders_id_seq', 1, false);

SELECT pg_catalog.setval('public.system_settings_id_seq', 1, true);

SELECT pg_catalog.setval('public.tags_id_seq', 1, false);

SELECT pg_catalog.setval('public.task_activities_id_seq', 1, false);

SELECT pg_catalog.setval('public.task_attachments_id_seq', 1, false);

SELECT pg_catalog.setval('public.task_comment_attachments_id_seq', 1, false);

SELECT pg_catalog.setval('public.task_comments_id_seq', 1, false);

SELECT pg_catalog.setval('public.task_dependencies_id_seq', 1, false);

SELECT pg_catalog.setval('public.task_subtask_attachments_id_seq', 1, false);

SELECT pg_catalog.setval('public.task_subtasks_id_seq', 1, false);

SELECT pg_catalog.setval('public.task_tag_id_seq', 1, false);

SELECT pg_catalog.setval('public.tasks_id_seq', 1, false);

SELECT pg_catalog.setval('public.tenant_role_work_counters_id_seq', 1, false);

SELECT pg_catalog.setval('public.tenant_work_counters_id_seq', 1, false);

SELECT pg_catalog.setval('public.tenants_id_seq', 1, true);

SELECT pg_catalog.setval('public.ticket_messages_id_seq', 1, false);

SELECT pg_catalog.setval('public.tickets_id_seq', 1, false);

SELECT pg_catalog.setval('public.timesheets_id_seq', 1, false);

SELECT pg_catalog.setval('public.training_courses_id_seq', 1, false);

SELECT pg_catalog.setval('public.training_nominations_id_seq', 1, false);

SELECT pg_catalog.setval('public.trip_section_fields_id_seq', 1, false);

SELECT pg_catalog.setval('public.trip_sections_id_seq', 1, false);

SELECT pg_catalog.setval('public.trips_id_seq', 1, false);

SELECT pg_catalog.setval('public.user_invites_id_seq', 1, false);

SELECT pg_catalog.setval('public.user_permission_overrides_id_seq', 1, false);

SELECT pg_catalog.setval('public.user_role_id_seq', 1, false);

SELECT pg_catalog.setval('public.user_security_events_id_seq', 1, false);

SELECT pg_catalog.setval('public.user_security_profiles_id_seq', 1, false);

SELECT pg_catalog.setval('public.user_sessions_id_seq', 1, false);

SELECT pg_catalog.setval('public.users_id_seq', 1, false);

SELECT pg_catalog.setval('public.vehicles_id_seq', 1, false);

SELECT pg_catalog.setval('public.voucher_attachments_id_seq', 1, false);

SELECT pg_catalog.setval('public.vouchers_id_seq', 1, false);

SELECT pg_catalog.setval('public.warehouses_id_seq', 1, false);

SELECT pg_catalog.setval('public.work_sites_id_seq', 1, false);

SELECT pg_catalog.setval('public.workflow_stages_id_seq', 1, false);

ALTER TABLE ONLY public.account_analyses
    ADD CONSTRAINT account_analyses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.account_balances
    ADD CONSTRAINT account_balances_account_id_fiscal_period_id_unique UNIQUE (account_id, fiscal_period_id);

ALTER TABLE ONLY public.account_balances
    ADD CONSTRAINT account_balances_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.salary_advance_postponements
    ADD CONSTRAINT advance_postpone_month_unique UNIQUE (salary_advance_request_id, year, month);

ALTER TABLE ONLY public.ai_brain_alerts
    ADD CONSTRAINT ai_brain_alerts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.api_refresh_tokens
    ADD CONSTRAINT api_refresh_tokens_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.api_refresh_tokens
    ADD CONSTRAINT api_refresh_tokens_token_hash_unique UNIQUE (token_hash);

ALTER TABLE ONLY public.appreciations
    ADD CONSTRAINT appreciations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.article_leads
    ADD CONSTRAINT article_leads_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.asset_additions
    ADD CONSTRAINT asset_additions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.asset_custody_logs
    ADD CONSTRAINT asset_custody_logs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.asset_depreciations
    ADD CONSTRAINT asset_depreciations_asset_id_period_unique UNIQUE (asset_id, period);

ALTER TABLE ONLY public.asset_depreciations
    ADD CONSTRAINT asset_depreciations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.assets
    ADD CONSTRAINT assets_asset_tag_unique UNIQUE (asset_tag);

ALTER TABLE ONLY public.assets
    ADD CONSTRAINT assets_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.attendance_logs
    ADD CONSTRAINT attendance_logs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.attendance_requests
    ADD CONSTRAINT attendance_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.attendances
    ADD CONSTRAINT attendances_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.attendances
    ADD CONSTRAINT attendances_user_id_date_unique UNIQUE (user_id, date);

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.auth_audit_logs
    ADD CONSTRAINT auth_audit_logs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.autonomous_system_alerts
    ADD CONSTRAINT autonomous_system_alerts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.autonomous_system_config
    ADD CONSTRAINT autonomous_system_config_key_unique UNIQUE (key);

ALTER TABLE ONLY public.autonomous_system_config
    ADD CONSTRAINT autonomous_system_config_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.autonomous_system_insights
    ADD CONSTRAINT autonomous_system_insights_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.autonomous_system_metrics
    ADD CONSTRAINT autonomous_system_metrics_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.autonomous_system_repair_logs
    ADD CONSTRAINT autonomous_system_repair_logs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.award_types
    ADD CONSTRAINT award_types_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.bank_accounts
    ADD CONSTRAINT bank_accounts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.bank_instrument_movements
    ADD CONSTRAINT bank_instrument_movements_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.bank_instruments
    ADD CONSTRAINT bank_instruments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.bank_statement_lines
    ADD CONSTRAINT bank_statement_lines_journal_entry_line_id_unique UNIQUE (journal_entry_line_id);

ALTER TABLE ONLY public.bank_statement_lines
    ADD CONSTRAINT bank_statement_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.blog_section_settings
    ADD CONSTRAINT blog_section_settings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.branches
    ADD CONSTRAINT branches_code_unique UNIQUE (code);

ALTER TABLE ONLY public.branches
    ADD CONSTRAINT branches_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.budgets
    ADD CONSTRAINT budgets_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);

ALTER TABLE ONLY public.calendar_events
    ADD CONSTRAINT calendar_events_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.cash_transfers
    ADD CONSTRAINT cash_transfers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.chart_of_accounts
    ADD CONSTRAINT chart_of_accounts_account_code_unique UNIQUE (account_code);

ALTER TABLE ONLY public.chart_of_accounts
    ADD CONSTRAINT chart_of_accounts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.cheques
    ADD CONSTRAINT cheques_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_activities
    ADD CONSTRAINT client_activities_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_assignments
    ADD CONSTRAINT client_assignments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_boq_items
    ADD CONSTRAINT client_boq_items_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_boqs
    ADD CONSTRAINT client_boqs_client_id_unique UNIQUE (client_id);

ALTER TABLE ONLY public.client_boqs
    ADD CONSTRAINT client_boqs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_documents
    ADD CONSTRAINT client_documents_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_file_invoice_payments
    ADD CONSTRAINT client_file_invoice_payments_payment_number_unique UNIQUE (payment_number);

ALTER TABLE ONLY public.client_file_invoice_payments
    ADD CONSTRAINT client_file_invoice_payments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_file_invoices
    ADD CONSTRAINT client_file_invoices_invoice_number_unique UNIQUE (invoice_number);

ALTER TABLE ONLY public.client_file_invoices
    ADD CONSTRAINT client_file_invoices_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_files
    ADD CONSTRAINT client_files_branch_id_file_number_unique UNIQUE (branch_id, file_number);

ALTER TABLE ONLY public.client_files
    ADD CONSTRAINT client_files_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_helpers
    ADD CONSTRAINT client_helpers_client_id_user_id_unique UNIQUE (client_id, user_id);

ALTER TABLE ONLY public.client_journey_stages
    ADD CONSTRAINT client_journey_stages_client_id_stage_unique UNIQUE (client_id, stage);

ALTER TABLE ONLY public.client_journey_stages
    ADD CONSTRAINT client_journey_stages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_material_returns
    ADD CONSTRAINT client_material_returns_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.client_materials
    ADD CONSTRAINT client_materials_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.clients
    ADD CONSTRAINT clients_email_unique UNIQUE (email);

ALTER TABLE ONLY public.clients
    ADD CONSTRAINT clients_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.contract_attachments
    ADD CONSTRAINT contract_attachments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.contract_payment_schedules
    ADD CONSTRAINT contract_payment_schedules_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.contracts
    ADD CONSTRAINT contracts_contract_number_unique UNIQUE (contract_number);

ALTER TABLE ONLY public.contracts
    ADD CONSTRAINT contracts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.contracts
    ADD CONSTRAINT contracts_price_quote_id_unique UNIQUE (price_quote_id);

ALTER TABLE ONLY public.cost_centers
    ADD CONSTRAINT cost_centers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.cost_centers
    ADD CONSTRAINT cost_centers_project_id_unique UNIQUE (project_id);

ALTER TABLE ONLY public.credit_notes
    ADD CONSTRAINT credit_notes_credit_note_number_unique UNIQUE (credit_note_number);

ALTER TABLE ONLY public.credit_notes
    ADD CONSTRAINT credit_notes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.crm_auto_assignments
    ADD CONSTRAINT crm_auto_assignments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.crm_auto_assignments
    ADD CONSTRAINT crm_auto_assignments_tenant_id_unique UNIQUE (tenant_id);

ALTER TABLE ONLY public.crm_options
    ADD CONSTRAINT crm_options_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.crm_options
    ADD CONSTRAINT crm_options_tenant_id_type_name_unique UNIQUE (tenant_id, type, name);

ALTER TABLE ONLY public.crm_team_user
    ADD CONSTRAINT crm_team_user_pkey PRIMARY KEY (crm_team_id, user_id);

ALTER TABLE ONLY public.crm_teams
    ADD CONSTRAINT crm_teams_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.currencies
    ADD CONSTRAINT currencies_currency_code_unique UNIQUE (currency_code);

ALTER TABLE ONLY public.currencies
    ADD CONSTRAINT currencies_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_tenant_id_code_unique UNIQUE (tenant_id, code);

ALTER TABLE ONLY public.custody_documents
    ADD CONSTRAINT custody_documents_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.custody_expenses
    ADD CONSTRAINT custody_expenses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.custody_renewals
    ADD CONSTRAINT custody_renewals_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.daily_work_sites
    ADD CONSTRAINT daily_work_sites_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.daily_work_sites
    ADD CONSTRAINT daily_work_sites_user_id_date_unique UNIQUE (user_id, date);

ALTER TABLE ONLY public.damage_records
    ADD CONSTRAINT damage_records_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dashboard_daily_metrics
    ADD CONSTRAINT dashboard_daily_metrics_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dashboard_daily_metrics
    ADD CONSTRAINT dashboard_daily_metrics_tenant_id_stat_date_unique UNIQUE (tenant_id, stat_date);

ALTER TABLE ONLY public.dashboard_daily_rollups
    ADD CONSTRAINT dashboard_daily_rollups_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dashboard_daily_rollups
    ADD CONSTRAINT dashboard_daily_rollups_tenant_client_date UNIQUE (tenant_id, client_id, stat_date);

ALTER TABLE ONLY public.dashboard_event_feed
    ADD CONSTRAINT dashboard_event_feed_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dashboard_snapshots
    ADD CONSTRAINT dashboard_snapshots_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dashboard_snapshots
    ADD CONSTRAINT dashboard_snapshots_snapshot_hash_unique UNIQUE (snapshot_hash);

ALTER TABLE ONLY public.dashboard_summary_cache
    ADD CONSTRAINT dashboard_summary_cache_cache_key_unique UNIQUE (cache_key);

ALTER TABLE ONLY public.dashboard_summary_cache
    ADD CONSTRAINT dashboard_summary_cache_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dashboard_user_work_counters
    ADD CONSTRAINT dashboard_user_work_counters_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dashboard_user_work_counters
    ADD CONSTRAINT dashboard_user_work_counters_user_id_tenant_id_unique UNIQUE (user_id, tenant_id);

ALTER TABLE ONLY public.deals
    ADD CONSTRAINT deals_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_code_unique UNIQUE (code);

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.designations
    ADD CONSTRAINT designations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.designations
    ADD CONSTRAINT designations_role_id_unique UNIQUE (role_id);

ALTER TABLE ONLY public.employee_documents
    ADD CONSTRAINT employee_documents_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.employee_performance
    ADD CONSTRAINT employee_performance_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.employee_performance
    ADD CONSTRAINT employee_performance_user_id_year_month_unique UNIQUE (user_id, year, month);

ALTER TABLE ONLY public.employee_shifts
    ADD CONSTRAINT employee_shifts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.employee_shifts
    ADD CONSTRAINT employee_shifts_user_id_shift_id_effective_from_unique UNIQUE (user_id, shift_id, effective_from);

ALTER TABLE ONLY public.erp_brain_alerts
    ADD CONSTRAINT erp_brain_alerts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.erp_brain_audit_runs
    ADD CONSTRAINT erp_brain_audit_runs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.erp_brain_health_snapshots
    ADD CONSTRAINT erp_brain_health_snapshots_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.estimates
    ADD CONSTRAINT estimates_estimate_number_unique UNIQUE (estimate_number);

ALTER TABLE ONLY public.estimates
    ADD CONSTRAINT estimates_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_expense_number_unique UNIQUE (expense_number);

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);

ALTER TABLE ONLY public.fiscal_periods
    ADD CONSTRAINT fiscal_periods_fiscal_year_period_number_unique UNIQUE (fiscal_year, period_number);

ALTER TABLE ONLY public.fiscal_periods
    ADD CONSTRAINT fiscal_periods_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.forgot_password_requests
    ADD CONSTRAINT forgot_password_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.government_invoices
    ADD CONSTRAINT government_invoices_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.inventory_items
    ADD CONSTRAINT inventory_items_asset_tag_unique UNIQUE (asset_tag);

ALTER TABLE ONLY public.inventory_items
    ADD CONSTRAINT inventory_items_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.inventory_transactions
    ADD CONSTRAINT inventory_transactions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.invoice_attachments
    ADD CONSTRAINT invoice_attachments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_invoice_number_unique UNIQUE (invoice_number);

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.job_applicant_status_logs
    ADD CONSTRAINT job_applicant_status_logs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.job_applicants
    ADD CONSTRAINT job_applicants_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.job_openings
    ADD CONSTRAINT job_openings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.journal_entries
    ADD CONSTRAINT journal_entries_entry_number_unique UNIQUE (entry_number);

ALTER TABLE ONLY public.journal_entries
    ADD CONSTRAINT journal_entries_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.journal_entry_lines
    ADD CONSTRAINT journal_entry_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.kpi_measurements
    ADD CONSTRAINT kpi_measurements_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.kpi_periods
    ADD CONSTRAINT kpi_periods_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.kpi_tasks
    ADD CONSTRAINT kpi_tasks_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.kpis
    ADD CONSTRAINT kpis_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_about_settings
    ADD CONSTRAINT landing_about_settings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_contacts
    ADD CONSTRAINT landing_contacts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_feature_items
    ADD CONSTRAINT landing_feature_items_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_footer_settings
    ADD CONSTRAINT landing_footer_settings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_process_steps
    ADD CONSTRAINT landing_process_steps_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_stat_section_settings
    ADD CONSTRAINT landing_stat_section_settings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_stats
    ADD CONSTRAINT landing_stats_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_trust_settings
    ADD CONSTRAINT landing_trust_settings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.landing_trusted_partners
    ADD CONSTRAINT landing_trusted_partners_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.lead_pipelines
    ADD CONSTRAINT lead_pipelines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.lead_statuses
    ADD CONSTRAINT lead_statuses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.lead_statuses
    ADD CONSTRAINT lead_statuses_tenant_id_key_unique UNIQUE (tenant_id, key);

ALTER TABLE ONLY public.lead_sub_statuses
    ADD CONSTRAINT lead_sub_statuses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.leave_balances
    ADD CONSTRAINT leave_balances_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.leave_balances
    ADD CONSTRAINT leave_balances_user_id_leave_type_id_year_unique UNIQUE (user_id, leave_type_id, year);

ALTER TABLE ONLY public.leave_types
    ADD CONSTRAINT leave_types_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.leaves
    ADD CONSTRAINT leaves_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.liabilities
    ADD CONSTRAINT liabilities_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.liability_payments
    ADD CONSTRAINT liability_payments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.medical_insurance_plans
    ADD CONSTRAINT medical_insurance_plans_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.module_settings
    ADD CONSTRAINT module_settings_key_unique UNIQUE (key);

ALTER TABLE ONLY public.module_settings
    ADD CONSTRAINT module_settings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT notifications_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.observability_error_logs
    ADD CONSTRAINT observability_error_logs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.observability_metrics_snapshots
    ADD CONSTRAINT observability_metrics_snapshots_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.observability_system_alerts
    ADD CONSTRAINT observability_system_alerts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.overtime_requests
    ADD CONSTRAINT overtime_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.overtime_requests
    ADD CONSTRAINT overtime_requests_user_id_year_month_unique UNIQUE (user_id, year, month);

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_payment_number_unique UNIQUE (payment_number);

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_tenant_id_idempotency_key_unique UNIQUE (tenant_id, idempotency_key);

ALTER TABLE ONLY public.payroll_schema
    ADD CONSTRAINT payroll_schema_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.penalties
    ADD CONSTRAINT penalties_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.penalty_types
    ADD CONSTRAINT penalty_types_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.permission_requests
    ADD CONSTRAINT permission_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.permissions
    ADD CONSTRAINT permissions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.permissions
    ADD CONSTRAINT permissions_slug_unique UNIQUE (slug);

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);

ALTER TABLE ONLY public.petty_cashes
    ADD CONSTRAINT petty_cashes_expense_number_unique UNIQUE (expense_number);

ALTER TABLE ONLY public.petty_cashes
    ADD CONSTRAINT petty_cashes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.platform_brands
    ADD CONSTRAINT platform_brands_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.price_quotes
    ADD CONSTRAINT price_quotes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.price_quotes
    ADD CONSTRAINT price_quotes_quote_number_unique UNIQUE (quote_number);

ALTER TABLE ONLY public.progress_claims
    ADD CONSTRAINT progress_claims_number_unique UNIQUE (number);

ALTER TABLE ONLY public.progress_claims
    ADD CONSTRAINT progress_claims_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.project_attachments
    ADD CONSTRAINT project_attachments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.project_boqs
    ADD CONSTRAINT project_boqs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.project_chat_messages
    ADD CONSTRAINT project_chat_messages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.project_chat_participant_states
    ADD CONSTRAINT project_chat_participant_states_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.project_chat_participant_states
    ADD CONSTRAINT project_chat_participant_states_project_id_user_id_unique UNIQUE (project_id, user_id);

ALTER TABLE ONLY public.project_design_stages
    ADD CONSTRAINT project_design_stages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.project_design_stages
    ADD CONSTRAINT project_design_stages_project_id_type_unique UNIQUE (project_id, type);

ALTER TABLE ONLY public.project_user
    ADD CONSTRAINT project_user_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.project_user
    ADD CONSTRAINT project_user_project_id_user_id_unique UNIQUE (project_id, user_id);

ALTER TABLE ONLY public.projects
    ADD CONSTRAINT projects_branch_id_code_unique UNIQUE (branch_id, code);

ALTER TABLE ONLY public.projects
    ADD CONSTRAINT projects_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.proposals
    ADD CONSTRAINT proposals_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.proposals
    ADD CONSTRAINT proposals_proposal_number_unique UNIQUE (proposal_number);

ALTER TABLE ONLY public.push_subscriptions
    ADD CONSTRAINT push_subscriptions_endpoint_unique UNIQUE (endpoint);

ALTER TABLE ONLY public.push_subscriptions
    ADD CONSTRAINT push_subscriptions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.qr_codes
    ADD CONSTRAINT qr_codes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.reconciliations
    ADD CONSTRAINT reconciliations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.request_approvals
    ADD CONSTRAINT request_approvals_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.resource_articles
    ADD CONSTRAINT resource_articles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.resource_articles
    ADD CONSTRAINT resource_articles_slug_unique UNIQUE (slug);

ALTER TABLE ONLY public.roadmap_milestones
    ADD CONSTRAINT roadmap_milestones_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.roadmap_phases
    ADD CONSTRAINT roadmap_phases_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.roadmap_task_assignees
    ADD CONSTRAINT roadmap_task_assignees_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.roadmap_task_assignees
    ADD CONSTRAINT roadmap_task_assignees_roadmap_task_id_user_id_unique UNIQUE (roadmap_task_id, user_id);

ALTER TABLE ONLY public.roadmap_tasks
    ADD CONSTRAINT roadmap_tasks_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.roadmaps
    ADD CONSTRAINT roadmaps_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.role_permission
    ADD CONSTRAINT role_permission_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.role_permission
    ADD CONSTRAINT role_permission_role_id_permission_id_unique UNIQUE (role_id, permission_id);

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_slug_unique UNIQUE (slug);

ALTER TABLE ONLY public.salaries
    ADD CONSTRAINT salaries_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.salaries
    ADD CONSTRAINT salaries_user_id_year_month_unique UNIQUE (user_id, year, month);

ALTER TABLE ONLY public.salary_adjustment_requests
    ADD CONSTRAINT salary_adjustment_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.salary_advance_postponements
    ADD CONSTRAINT salary_advance_postponements_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.salary_advance_requests
    ADD CONSTRAINT salary_advance_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.settlement_entries
    ADD CONSTRAINT settlement_entries_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.shifts
    ADD CONSTRAINT shifts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.short_leave_requests
    ADD CONSTRAINT short_leave_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.site_contact_infos
    ADD CONSTRAINT site_contact_infos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.site_contact_infos
    ADD CONSTRAINT site_contact_infos_slug_unique UNIQUE (slug);

ALTER TABLE ONLY public.site_services
    ADD CONSTRAINT site_services_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.site_services
    ADD CONSTRAINT site_services_slug_unique UNIQUE (slug);

ALTER TABLE ONLY public.stock_count_lines
    ADD CONSTRAINT stock_count_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.stock_counts
    ADD CONSTRAINT stock_counts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_tenant_id_number_unique UNIQUE (tenant_id, number);

ALTER TABLE ONLY public.supplier_invoices
    ADD CONSTRAINT supplier_invoices_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.supplier_payments
    ADD CONSTRAINT supplier_payments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_tenant_id_number_unique UNIQUE (tenant_id, number);

ALTER TABLE ONLY public.system_settings
    ADD CONSTRAINT system_settings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tags
    ADD CONSTRAINT tags_name_unique UNIQUE (name);

ALTER TABLE ONLY public.tags
    ADD CONSTRAINT tags_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_activities
    ADD CONSTRAINT task_activities_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_attachments
    ADD CONSTRAINT task_attachments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_comment_attachments
    ADD CONSTRAINT task_comment_attachments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_comments
    ADD CONSTRAINT task_comments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_dependencies
    ADD CONSTRAINT task_dependencies_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_dependencies
    ADD CONSTRAINT task_dependencies_task_id_depends_on_task_id_unique UNIQUE (task_id, depends_on_task_id);

ALTER TABLE ONLY public.task_subtask_attachments
    ADD CONSTRAINT task_subtask_attachments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_subtasks
    ADD CONSTRAINT task_subtasks_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_tag
    ADD CONSTRAINT task_tag_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.task_tag
    ADD CONSTRAINT task_tag_task_id_tag_id_unique UNIQUE (task_id, tag_id);

ALTER TABLE ONLY public.tasks
    ADD CONSTRAINT tasks_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tenant_role_work_counters
    ADD CONSTRAINT tenant_role_work_counters_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tenant_role_work_counters
    ADD CONSTRAINT tenant_role_work_counters_tenant_id_role_key_unique UNIQUE (tenant_id, role_key);

ALTER TABLE ONLY public.tenant_work_counters
    ADD CONSTRAINT tenant_work_counters_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tenant_work_counters
    ADD CONSTRAINT tenant_work_counters_tenant_id_unique UNIQUE (tenant_id);

ALTER TABLE ONLY public.tenants
    ADD CONSTRAINT tenants_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tenants
    ADD CONSTRAINT tenants_slug_unique UNIQUE (slug);

ALTER TABLE ONLY public.ticket_messages
    ADD CONSTRAINT ticket_messages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_ticket_number_unique UNIQUE (ticket_number);

ALTER TABLE ONLY public.timesheets
    ADD CONSTRAINT timesheets_attendance_log_id_unique UNIQUE (attendance_log_id);

ALTER TABLE ONLY public.timesheets
    ADD CONSTRAINT timesheets_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.training_courses
    ADD CONSTRAINT training_courses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.training_nominations
    ADD CONSTRAINT training_nominations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.training_nominations
    ADD CONSTRAINT training_nominations_training_course_id_user_id_unique UNIQUE (training_course_id, user_id);

ALTER TABLE ONLY public.trip_section_fields
    ADD CONSTRAINT trip_section_fields_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.trip_sections
    ADD CONSTRAINT trip_sections_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.trips
    ADD CONSTRAINT trips_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.user_invites
    ADD CONSTRAINT user_invites_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.user_invites
    ADD CONSTRAINT user_invites_token_hash_unique UNIQUE (token_hash);

ALTER TABLE ONLY public.user_permission_overrides
    ADD CONSTRAINT user_permission_overrides_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.user_permission_overrides
    ADD CONSTRAINT user_permission_overrides_user_id_permission_id_unique UNIQUE (user_id, permission_id);

ALTER TABLE ONLY public.user_role
    ADD CONSTRAINT user_role_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.user_role
    ADD CONSTRAINT user_role_user_id_role_id_unique UNIQUE (user_id, role_id);

ALTER TABLE ONLY public.user_security_events
    ADD CONSTRAINT user_security_events_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.user_security_profiles
    ADD CONSTRAINT user_security_profiles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.user_security_profiles
    ADD CONSTRAINT user_security_profiles_user_id_unique UNIQUE (user_id);

ALTER TABLE ONLY public.user_sessions
    ADD CONSTRAINT user_sessions_laravel_session_id_unique UNIQUE (laravel_session_id);

ALTER TABLE ONLY public.user_sessions
    ADD CONSTRAINT user_sessions_personal_access_token_id_unique UNIQUE (personal_access_token_id);

ALTER TABLE ONLY public.user_sessions
    ADD CONSTRAINT user_sessions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.user_work_site
    ADD CONSTRAINT user_work_site_pkey PRIMARY KEY (user_id, work_site_id);

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_employee_code_unique UNIQUE (employee_code);

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.vehicles
    ADD CONSTRAINT vehicles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.vehicles
    ADD CONSTRAINT vehicles_plate_number_unique UNIQUE (plate_number);

ALTER TABLE ONLY public.voucher_attachments
    ADD CONSTRAINT voucher_attachments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.voucher_counters
    ADD CONSTRAINT voucher_counters_pkey PRIMARY KEY (type);

ALTER TABLE ONLY public.vouchers
    ADD CONSTRAINT vouchers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.vouchers
    ADD CONSTRAINT vouchers_source_type_source_id_unique UNIQUE (source_type, source_id);

ALTER TABLE ONLY public.vouchers
    ADD CONSTRAINT vouchers_type_number_unique UNIQUE (type, number);

ALTER TABLE ONLY public.warehouses
    ADD CONSTRAINT warehouses_code_unique UNIQUE (code);

ALTER TABLE ONLY public.warehouses
    ADD CONSTRAINT warehouses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.work_sites
    ADD CONSTRAINT work_sites_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.workflow_stages
    ADD CONSTRAINT workflow_stages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.workflow_stages
    ADD CONSTRAINT workflow_stages_tenant_id_key_unique UNIQUE (tenant_id, key);

CREATE INDEX account_analyses_tenant_id_index ON public.account_analyses USING btree (tenant_id);

CREATE INDEX account_balances_fiscal_period_id_account_id_index ON public.account_balances USING btree (fiscal_period_id, account_id);

CREATE INDEX account_balances_tenant_id_index ON public.account_balances USING btree (tenant_id);

CREATE INDEX ai_brain_alerts_category_index ON public.ai_brain_alerts USING btree (category);

CREATE INDEX ai_brain_alerts_severity_index ON public.ai_brain_alerts USING btree (severity);

CREATE INDEX api_refresh_tokens_expires_at_index ON public.api_refresh_tokens USING btree (expires_at);

CREATE INDEX api_refresh_tokens_personal_access_token_id_index ON public.api_refresh_tokens USING btree (personal_access_token_id);

CREATE INDEX api_refresh_tokens_revoked_at_index ON public.api_refresh_tokens USING btree (revoked_at);

CREATE INDEX appreciations_tenant_id_index ON public.appreciations USING btree (tenant_id);

CREATE INDEX appreciations_user_id_award_date_index ON public.appreciations USING btree (user_id, award_date);

CREATE INDEX assets_assigned_to_index ON public.assets USING btree (assigned_to);

CREATE INDEX assets_inventory_item_id_status_index ON public.assets USING btree (inventory_item_id, status);

CREATE INDEX assets_place_index ON public.assets USING btree (place);

CREATE INDEX assets_status_index ON public.assets USING btree (status);

CREATE INDEX assets_tenant_id_index ON public.assets USING btree (tenant_id);

CREATE INDEX attendance_logs_date_index ON public.attendance_logs USING btree (date);

CREATE INDEX attendance_logs_tenant_id_index ON public.attendance_logs USING btree (tenant_id);

CREATE INDEX attendance_logs_user_id_date_index ON public.attendance_logs USING btree (user_id, date);

CREATE INDEX attendance_requests_date_index ON public.attendance_requests USING btree (date);

CREATE INDEX attendance_requests_tenant_id_index ON public.attendance_requests USING btree (tenant_id);

CREATE INDEX attendance_requests_user_id_status_index ON public.attendance_requests USING btree (user_id, status);

CREATE INDEX attendances_date_index ON public.attendances USING btree (date);

CREATE INDEX attendances_date_status_index ON public.attendances USING btree (date, status);

CREATE INDEX attendances_tenant_id_index ON public.attendances USING btree (tenant_id);

CREATE INDEX attendances_user_id_date_index ON public.attendances USING btree (user_id, date);

CREATE INDEX attendances_user_id_index ON public.attendances USING btree (user_id);

CREATE INDEX audit_logs_action_index ON public.audit_logs USING btree (action);

CREATE INDEX audit_logs_created_at_index ON public.audit_logs USING btree (created_at);

CREATE INDEX audit_logs_model_type_model_id_index ON public.audit_logs USING btree (model_type, model_id);

CREATE INDEX audit_logs_tenant_id_index ON public.audit_logs USING btree (tenant_id);

CREATE INDEX audit_logs_user_id_created_at_index ON public.audit_logs USING btree (user_id, created_at);

CREATE INDEX auth_audit_logs_action_index ON public.auth_audit_logs USING btree (action);

CREATE INDEX auth_audit_logs_api_refresh_token_id_index ON public.auth_audit_logs USING btree (api_refresh_token_id);

CREATE INDEX auth_audit_logs_created_at_index ON public.auth_audit_logs USING btree (created_at);

CREATE INDEX auth_audit_logs_personal_access_token_id_index ON public.auth_audit_logs USING btree (personal_access_token_id);

CREATE INDEX auth_audit_logs_risk_level_index ON public.auth_audit_logs USING btree (risk_level);

CREATE INDEX auth_audit_logs_risk_score_index ON public.auth_audit_logs USING btree (risk_score);

CREATE INDEX autonomous_system_alerts_category_index ON public.autonomous_system_alerts USING btree (category);

CREATE INDEX autonomous_system_alerts_severity_index ON public.autonomous_system_alerts USING btree (severity);

CREATE INDEX autonomous_system_alerts_status_index ON public.autonomous_system_alerts USING btree (status);

CREATE INDEX autonomous_system_insights_generated_at_index ON public.autonomous_system_insights USING btree (generated_at);

CREATE INDEX autonomous_system_insights_module_index ON public.autonomous_system_insights USING btree (module);

CREATE INDEX autonomous_system_insights_type_index ON public.autonomous_system_insights USING btree (type);

CREATE INDEX autonomous_system_metrics_category_index ON public.autonomous_system_metrics USING btree (category);

CREATE INDEX autonomous_system_metrics_measured_at_index ON public.autonomous_system_metrics USING btree (measured_at);

CREATE INDEX autonomous_system_metrics_name_index ON public.autonomous_system_metrics USING btree (name);

CREATE INDEX autonomous_system_repair_logs_action_index ON public.autonomous_system_repair_logs USING btree (action);

CREATE INDEX award_types_tenant_id_index ON public.award_types USING btree (tenant_id);

CREATE INDEX bank_accounts_account_id_index ON public.bank_accounts USING btree (account_id);

CREATE INDEX bank_accounts_account_number_index ON public.bank_accounts USING btree (account_number);

CREATE INDEX bank_accounts_status_currency_index ON public.bank_accounts USING btree (status, currency);

CREATE INDEX bank_accounts_tenant_id_index ON public.bank_accounts USING btree (tenant_id);

CREATE INDEX bank_instrument_movements_account_id_index ON public.bank_instrument_movements USING btree (account_id);

CREATE INDEX bank_instrument_movements_bank_instrument_id_child_index ON public.bank_instrument_movements USING btree (bank_instrument_id);

CREATE INDEX bank_instrument_movements_tenant_id_index ON public.bank_instrument_movements USING btree (tenant_id);

CREATE INDEX bank_instruments_kind_status_index ON public.bank_instruments USING btree (kind, status);

CREATE INDEX bank_instruments_tenant_id_index ON public.bank_instruments USING btree (tenant_id);

CREATE INDEX bank_statement_lines_reconciliation_id_child_index ON public.bank_statement_lines USING btree (reconciliation_id);

CREATE INDEX branches_is_active_created_at_index ON public.branches USING btree (is_active, created_at);

CREATE INDEX branches_tenant_id_created_at_index ON public.branches USING btree (tenant_id, created_at);

CREATE INDEX branches_tenant_id_index ON public.branches USING btree (tenant_id);

CREATE INDEX budgets_tenant_id_index ON public.budgets USING btree (tenant_id);

CREATE INDEX budgets_year_index ON public.budgets USING btree (year);

CREATE INDEX calendar_events_client_document_id_index ON public.calendar_events USING btree (client_document_id);

CREATE INDEX calendar_events_start_date_end_date_index ON public.calendar_events USING btree (start_date, end_date);

CREATE INDEX calendar_events_tenant_id_index ON public.calendar_events USING btree (tenant_id);

CREATE INDEX calendar_events_tenant_id_start_date_index ON public.calendar_events USING btree (tenant_id, start_date);

CREATE INDEX calendar_events_type_index ON public.calendar_events USING btree (type);

CREATE INDEX calendar_events_user_id_start_date_index ON public.calendar_events USING btree (user_id, start_date);

CREATE INDEX cash_transfers_cost_center_id_index ON public.cash_transfers USING btree (cost_center_id);

CREATE INDEX cash_transfers_project_id_index ON public.cash_transfers USING btree (project_id);

CREATE INDEX cash_transfers_tenant_id_index ON public.cash_transfers USING btree (tenant_id);

CREATE INDEX cash_transfers_transfer_date_index ON public.cash_transfers USING btree (transfer_date);

CREATE INDEX chart_of_accounts_account_type_is_active_index ON public.chart_of_accounts USING btree (account_type, is_active);

CREATE INDEX chart_of_accounts_normal_balance_index ON public.chart_of_accounts USING btree (normal_balance);

CREATE INDEX chart_of_accounts_parent_account_id_index ON public.chart_of_accounts USING btree (parent_account_id);

CREATE INDEX chart_of_accounts_system_key_index ON public.chart_of_accounts USING btree (system_key);

CREATE INDEX chart_of_accounts_tenant_id_index ON public.chart_of_accounts USING btree (tenant_id);

CREATE INDEX cheques_cost_center_id_index ON public.cheques USING btree (cost_center_id);

CREATE INDEX cheques_direction_status_index ON public.cheques USING btree (direction, status);

CREATE INDEX cheques_due_date_index ON public.cheques USING btree (due_date);

CREATE INDEX cheques_payment_id_index ON public.cheques USING btree (payment_id);

CREATE INDEX cheques_project_id_index ON public.cheques USING btree (project_id);

CREATE INDEX cheques_supplier_payment_id_index ON public.cheques USING btree (supplier_payment_id);

CREATE INDEX cheques_tenant_id_index ON public.cheques USING btree (tenant_id);

CREATE INDEX client_activities_action_index ON public.client_activities USING btree (action);

CREATE INDEX client_activities_client_id_created_at_index ON public.client_activities USING btree (client_id, created_at);

CREATE INDEX client_activities_client_id_index ON public.client_activities USING btree (client_id);

CREATE INDEX client_activities_created_at_index ON public.client_activities USING btree (created_at);

CREATE INDEX client_activities_subject_type_subject_id_index ON public.client_activities USING btree (subject_type, subject_id);

CREATE INDEX client_activities_tenant_id_index ON public.client_activities USING btree (tenant_id);

CREATE INDEX client_activities_user_id_index ON public.client_activities USING btree (user_id);

CREATE INDEX client_assignments_client_id_completed_at_index ON public.client_assignments USING btree (client_id, completed_at);

CREATE INDEX client_assignments_user_id_completed_at_index ON public.client_assignments USING btree (user_id, completed_at);

CREATE INDEX client_boq_items_client_boq_id_child_index ON public.client_boq_items USING btree (client_boq_id);

CREATE INDEX client_documents_client_id_index ON public.client_documents USING btree (client_id);

CREATE INDEX client_documents_file_type_index ON public.client_documents USING btree (file_type);

CREATE INDEX client_documents_tenant_id_index ON public.client_documents USING btree (tenant_id);

CREATE INDEX client_documents_uploaded_by_index ON public.client_documents USING btree (uploaded_by);

CREATE INDEX client_file_invoice_payments_client_file_id_index ON public.client_file_invoice_payments USING btree (client_file_id);

CREATE INDEX client_file_invoice_payments_client_file_invoice_id_index ON public.client_file_invoice_payments USING btree (client_file_invoice_id);

CREATE INDEX client_file_invoice_payments_cost_center_id_index ON public.client_file_invoice_payments USING btree (cost_center_id);

CREATE INDEX client_file_invoice_payments_custody_id_index ON public.client_file_invoice_payments USING btree (custody_id);

CREATE INDEX client_file_invoice_payments_payment_date_index ON public.client_file_invoice_payments USING btree (payment_date);

CREATE INDEX client_file_invoice_payments_tenant_id_index ON public.client_file_invoice_payments USING btree (tenant_id);

CREATE INDEX client_file_invoices_client_file_id_index ON public.client_file_invoices USING btree (client_file_id);

CREATE INDEX client_file_invoices_status_index ON public.client_file_invoices USING btree (status);

CREATE INDEX client_file_invoices_tenant_id_index ON public.client_file_invoices USING btree (tenant_id);

CREATE INDEX client_files_branch_id_file_number_index ON public.client_files USING btree (branch_id, file_number);

CREATE INDEX client_files_client_id_index ON public.client_files USING btree (client_id);

CREATE INDEX client_files_file_number_index ON public.client_files USING btree (file_number);

CREATE INDEX client_files_legal_entity_index ON public.client_files USING btree (legal_entity);

CREATE INDEX client_files_renewal_date_index ON public.client_files USING btree (renewal_date);

CREATE INDEX client_files_tenant_id_index ON public.client_files USING btree (tenant_id);

CREATE INDEX client_material_returns_client_id_child_index ON public.client_material_returns USING btree (client_id);

CREATE INDEX client_material_returns_client_id_index ON public.client_material_returns USING btree (client_id);

CREATE INDEX client_material_returns_tenant_id_index ON public.client_material_returns USING btree (tenant_id);

CREATE INDEX client_materials_client_id_child_index ON public.client_materials USING btree (client_id);

CREATE INDEX client_materials_warehouse_id_index ON public.client_materials USING btree (warehouse_id);

CREATE INDEX client_materials_project_id_index ON public.client_materials USING btree (project_id);

CREATE INDEX clients_branch_id_sort_order_id_index ON public.clients USING btree (branch_id, sort_order, id);

CREATE INDEX clients_created_at_index ON public.clients USING btree (created_at);

CREATE INDEX clients_follow_up_at_index ON public.clients USING btree (follow_up_at);

CREATE INDEX clients_lead_sub_status_id_index ON public.clients USING btree (lead_sub_status_id);

CREATE INDEX clients_status_created_at_index ON public.clients USING btree (status, created_at);

CREATE INDEX clients_status_index ON public.clients USING btree (status);

CREATE INDEX clients_tenant_id_created_at_index ON public.clients USING btree (tenant_id, created_at);

CREATE INDEX clients_tenant_id_index ON public.clients USING btree (tenant_id);

CREATE INDEX contract_attachments_contract_id_index ON public.contract_attachments USING btree (contract_id);

CREATE INDEX contract_attachments_tenant_id_index ON public.contract_attachments USING btree (tenant_id);

CREATE INDEX contract_payment_schedules_contract_id_status_index ON public.contract_payment_schedules USING btree (contract_id, status);

CREATE INDEX contract_payment_schedules_tenant_id_contract_id_index ON public.contract_payment_schedules USING btree (tenant_id, contract_id);

CREATE INDEX contracts_client_id_index ON public.contracts USING btree (client_id);

CREATE INDEX contracts_location_type_id_index ON public.contracts USING btree (location_type, location_id);

CREATE INDEX contracts_project_id_child_index ON public.contracts USING btree (project_id);

CREATE INDEX contracts_start_date_end_date_index ON public.contracts USING btree (start_date, end_date);

CREATE INDEX contracts_status_created_at_index ON public.contracts USING btree (status, created_at);

CREATE INDEX contracts_status_index ON public.contracts USING btree (status);

CREATE INDEX contracts_tenant_id_created_at_index ON public.contracts USING btree (tenant_id, created_at);

CREATE INDEX contracts_tenant_id_index ON public.contracts USING btree (tenant_id);

CREATE INDEX cost_centers_branch_id_index ON public.cost_centers USING btree (branch_id);

CREATE INDEX cost_centers_tenant_id_index ON public.cost_centers USING btree (tenant_id);

CREATE INDEX credit_notes_client_id_status_index ON public.credit_notes USING btree (client_id, status);

CREATE INDEX credit_notes_invoice_id_index ON public.credit_notes USING btree (invoice_id);

CREATE INDEX credit_notes_issue_date_index ON public.credit_notes USING btree (issue_date);

CREATE INDEX credit_notes_tenant_id_created_at_index ON public.credit_notes USING btree (tenant_id, created_at);

CREATE INDEX credit_notes_tenant_id_index ON public.credit_notes USING btree (tenant_id);

CREATE INDEX currencies_is_active_sort_order_index ON public.currencies USING btree (is_active, sort_order);

CREATE INDEX custodies_branch_id_index ON public.custodies USING btree (branch_id);

CREATE INDEX custodies_client_id_index ON public.custodies USING btree (client_id);

CREATE INDEX custodies_cost_center_id_index ON public.custodies USING btree (cost_center_id);

CREATE INDEX custodies_employee_id_index ON public.custodies USING btree (employee_id);

CREATE INDEX custodies_status_index ON public.custodies USING btree (status);

CREATE INDEX custodies_tenant_id_created_at_index ON public.custodies USING btree (tenant_id, created_at);

CREATE INDEX custodies_tenant_id_index ON public.custodies USING btree (tenant_id);

CREATE INDEX custody_documents_custody_expense_id_index ON public.custody_documents USING btree (custody_expense_id);

CREATE INDEX custody_documents_custody_id_index ON public.custody_documents USING btree (custody_id);

CREATE INDEX custody_documents_tenant_id_created_at_index ON public.custody_documents USING btree (tenant_id, created_at);

CREATE INDEX custody_documents_tenant_id_index ON public.custody_documents USING btree (tenant_id);

CREATE INDEX custody_expenses_cost_center_id_index ON public.custody_expenses USING btree (cost_center_id);

CREATE INDEX custody_expenses_custody_id_index ON public.custody_expenses USING btree (custody_id);

CREATE INDEX custody_expenses_expense_date_index ON public.custody_expenses USING btree (expense_date);

CREATE INDEX custody_expenses_status_index ON public.custody_expenses USING btree (status);

CREATE INDEX custody_expenses_tenant_id_created_at_index ON public.custody_expenses USING btree (tenant_id, created_at);

CREATE INDEX custody_expenses_tenant_id_index ON public.custody_expenses USING btree (tenant_id);

CREATE INDEX custody_renewals_custody_id_index ON public.custody_renewals USING btree (custody_id);

CREATE INDEX custody_renewals_renewed_at_index ON public.custody_renewals USING btree (renewed_at);

CREATE INDEX custody_renewals_tenant_id_index ON public.custody_renewals USING btree (tenant_id);

CREATE INDEX daily_work_sites_tenant_id_index ON public.daily_work_sites USING btree (tenant_id);

CREATE INDEX damage_records_approved_at_index ON public.damage_records USING btree (approved_at);

CREATE INDEX damage_records_item_id_created_at_index ON public.damage_records USING btree (item_id, created_at);

CREATE INDEX damage_records_tenant_id_index ON public.damage_records USING btree (tenant_id);

CREATE INDEX dashboard_daily_metrics_stat_date_index ON public.dashboard_daily_metrics USING btree (stat_date);

CREATE INDEX dashboard_daily_metrics_tenant_id_index ON public.dashboard_daily_metrics USING btree (tenant_id);

CREATE INDEX dashboard_daily_metrics_tenant_id_stat_date_index ON public.dashboard_daily_metrics USING btree (tenant_id, stat_date);

CREATE INDEX dashboard_daily_rollups_stat_date_index ON public.dashboard_daily_rollups USING btree (stat_date);

CREATE INDEX dashboard_daily_rollups_tenant_id_index ON public.dashboard_daily_rollups USING btree (tenant_id);

CREATE INDEX dashboard_event_feed_client_id_index ON public.dashboard_event_feed USING btree (client_id);

CREATE INDEX dashboard_event_feed_tenant_id_created_at_index ON public.dashboard_event_feed USING btree (tenant_id, created_at);

CREATE INDEX dashboard_event_feed_tenant_id_index ON public.dashboard_event_feed USING btree (tenant_id);

CREATE INDEX dashboard_event_feed_type_index ON public.dashboard_event_feed USING btree (type);

CREATE INDEX dashboard_snapshots_computed_at_index ON public.dashboard_snapshots USING btree (computed_at);

CREATE INDEX dashboard_snapshots_tenant_id_index ON public.dashboard_snapshots USING btree (tenant_id);

CREATE INDEX dashboard_summary_cache_expires_at_index ON public.dashboard_summary_cache USING btree (expires_at);

CREATE INDEX dashboard_summary_cache_tenant_id_expires_at_index ON public.dashboard_summary_cache USING btree (tenant_id, expires_at);

CREATE INDEX dashboard_summary_cache_tenant_id_index ON public.dashboard_summary_cache USING btree (tenant_id);

CREATE INDEX dashboard_user_work_counters_tenant_id_index ON public.dashboard_user_work_counters USING btree (tenant_id);

CREATE INDEX dashboard_user_work_counters_tenant_id_user_id_index ON public.dashboard_user_work_counters USING btree (tenant_id, user_id);

CREATE INDEX dashboard_user_work_counters_user_id_index ON public.dashboard_user_work_counters USING btree (user_id);

CREATE INDEX deals_client_id_stage_index ON public.deals USING btree (client_id, stage);

CREATE INDEX deals_owner_id_index ON public.deals USING btree (owner_id);

CREATE INDEX deals_tenant_id_stage_index ON public.deals USING btree (tenant_id, stage);

CREATE INDEX departments_tenant_id_index ON public.departments USING btree (tenant_id);

CREATE INDEX designations_tenant_id_index ON public.designations USING btree (tenant_id);

CREATE INDEX employee_documents_tenant_id_index ON public.employee_documents USING btree (tenant_id);

CREATE INDEX employee_documents_user_id_document_type_index ON public.employee_documents USING btree (user_id, document_type);

CREATE INDEX employee_performance_tenant_id_index ON public.employee_performance USING btree (tenant_id);

CREATE INDEX employee_performance_user_id_year_month_index ON public.employee_performance USING btree (user_id, year, month);

CREATE INDEX employee_shifts_tenant_id_index ON public.employee_shifts USING btree (tenant_id);

CREATE INDEX employee_shifts_user_id_is_active_index ON public.employee_shifts USING btree (user_id, is_active);

CREATE INDEX erp_brain_alerts_category_index ON public.erp_brain_alerts USING btree (category);

CREATE INDEX erp_brain_alerts_resolved_created_at_index ON public.erp_brain_alerts USING btree (resolved, created_at);

CREATE INDEX erp_brain_alerts_severity_index ON public.erp_brain_alerts USING btree (severity);

CREATE INDEX erp_brain_audit_runs_type_started_at_index ON public.erp_brain_audit_runs USING btree (type, started_at);

CREATE INDEX erp_brain_health_snapshots_measured_at_index ON public.erp_brain_health_snapshots USING btree (measured_at);

CREATE INDEX erp_brain_health_snapshots_status_index ON public.erp_brain_health_snapshots USING btree (status);

CREATE INDEX estimates_client_id_status_index ON public.estimates USING btree (client_id, status);

CREATE INDEX estimates_created_by_index ON public.estimates USING btree (created_by);

CREATE INDEX estimates_status_estimate_date_index ON public.estimates USING btree (status, estimate_date);

CREATE INDEX estimates_tenant_id_created_at_index ON public.estimates USING btree (tenant_id, created_at);

CREATE INDEX estimates_tenant_id_index ON public.estimates USING btree (tenant_id);

CREATE INDEX expenses_account_id_status_index ON public.expenses USING btree (account_id, status);

CREATE INDEX expenses_bank_account_id_status_index ON public.expenses USING btree (bank_account_id, status);

CREATE INDEX expenses_category_status_index ON public.expenses USING btree (category, status);

CREATE INDEX expenses_cost_center_id_index ON public.expenses USING btree (cost_center_id);

CREATE INDEX expenses_created_by_index ON public.expenses USING btree (created_by);

CREATE INDEX expenses_expense_date_index ON public.expenses USING btree (expense_date);

CREATE INDEX expenses_fiscal_period_id_index ON public.expenses USING btree (fiscal_period_id);

CREATE INDEX expenses_fiscal_period_id_status_index ON public.expenses USING btree (fiscal_period_id, status);

CREATE INDEX expenses_payment_method_status_index ON public.expenses USING btree (payment_method, status);

CREATE INDEX expenses_project_id_expense_date_index ON public.expenses USING btree (project_id, expense_date);

CREATE INDEX expenses_status_expense_date_index ON public.expenses USING btree (status, expense_date);

CREATE INDEX expenses_supplier_id_index ON public.expenses USING btree (supplier_id);

CREATE INDEX expenses_tenant_id_created_at_index ON public.expenses USING btree (tenant_id, created_at);

CREATE INDEX expenses_tenant_id_index ON public.expenses USING btree (tenant_id);

CREATE INDEX fiscal_periods_status_fiscal_year_index ON public.fiscal_periods USING btree (status, fiscal_year);

CREATE INDEX fiscal_periods_tenant_id_index ON public.fiscal_periods USING btree (tenant_id);

CREATE INDEX forgot_password_requests_email_index ON public.forgot_password_requests USING btree (email);

CREATE INDEX forgot_password_requests_reviewed_at_index ON public.forgot_password_requests USING btree (reviewed_at);

CREATE INDEX forgot_password_requests_reviewed_by_index ON public.forgot_password_requests USING btree (reviewed_by);

CREATE INDEX forgot_password_requests_status_index ON public.forgot_password_requests USING btree (status);

CREATE INDEX fpr_email_status_created_idx ON public.forgot_password_requests USING btree (email, status, created_at);

CREATE INDEX government_invoices_created_by_index ON public.government_invoices USING btree (created_by);

CREATE INDEX government_invoices_custody_id_index ON public.government_invoices USING btree (custody_id);

CREATE INDEX government_invoices_employee_id_index ON public.government_invoices USING btree (employee_id);

CREATE INDEX government_invoices_government_entity_index ON public.government_invoices USING btree (government_entity);

CREATE INDEX government_invoices_source_created_at_index ON public.government_invoices USING btree (source, created_at);

CREATE INDEX government_invoices_status_invoice_date_index ON public.government_invoices USING btree (status, invoice_date);

CREATE INDEX government_invoices_tenant_id_index ON public.government_invoices USING btree (tenant_id);

CREATE INDEX idx_article_leads_article_id ON public.article_leads USING btree (resource_article_id);

CREATE INDEX idx_article_leads_created_at ON public.article_leads USING btree (created_at);

CREATE INDEX idx_article_leads_email ON public.article_leads USING btree (email);

CREATE INDEX idx_article_leads_phone ON public.article_leads USING btree (phone);

CREATE INDEX idx_resource_articles_category ON public.resource_articles USING btree (category);

CREATE INDEX idx_resource_articles_is_free ON public.resource_articles USING btree (is_free);

CREATE INDEX idx_resource_articles_published ON public.resource_articles USING btree (status, published_at);

CREATE INDEX idx_resource_articles_status ON public.resource_articles USING btree (status);

CREATE INDEX inventory_items_asset_group_index ON public.inventory_items USING btree (asset_group);

CREATE INDEX inventory_items_assigned_to_index ON public.inventory_items USING btree (assigned_to);

CREATE INDEX inventory_items_category_status_index ON public.inventory_items USING btree (category, status);

CREATE INDEX inventory_items_status_index ON public.inventory_items USING btree (status);

CREATE INDEX inventory_items_tenant_id_index ON public.inventory_items USING btree (tenant_id);

CREATE INDEX inventory_items_warehouse_id_index ON public.inventory_items USING btree (warehouse_id);

CREATE INDEX inventory_transactions_assigned_to_index ON public.inventory_transactions USING btree (assigned_to);

CREATE INDEX inventory_transactions_item_id_transaction_date_index ON public.inventory_transactions USING btree (item_id, transaction_date);

CREATE INDEX inventory_transactions_tenant_id_index ON public.inventory_transactions USING btree (tenant_id);

CREATE INDEX inventory_transactions_transaction_type_transaction_date_index ON public.inventory_transactions USING btree (transaction_type, transaction_date);

CREATE INDEX invoice_attachments_invoice_id_index ON public.invoice_attachments USING btree (invoice_id);

CREATE INDEX invoice_attachments_tenant_id_index ON public.invoice_attachments USING btree (tenant_id);

CREATE INDEX invoices_client_id_created_at_index ON public.invoices USING btree (client_id, created_at);

CREATE INDEX invoices_client_id_status_index ON public.invoices USING btree (client_id, status);

CREATE INDEX invoices_contract_id_status_index ON public.invoices USING btree (contract_id, status);

CREATE INDEX invoices_cost_center_id_index ON public.invoices USING btree (cost_center_id);

CREATE INDEX invoices_created_at_index ON public.invoices USING btree (created_at);

CREATE INDEX invoices_created_by_index ON public.invoices USING btree (created_by);

CREATE INDEX invoices_fiscal_period_id_status_index ON public.invoices USING btree (fiscal_period_id, status);

CREATE INDEX invoices_invoice_date_index ON public.invoices USING btree (invoice_date);

CREATE INDEX invoices_is_tax_invoice_index ON public.invoices USING btree (is_tax_invoice);

CREATE INDEX invoices_progress_claim_id_index ON public.invoices USING btree (progress_claim_id);

CREATE INDEX invoices_project_id_status_index ON public.invoices USING btree (project_id, status);

CREATE INDEX invoices_status_due_date_index ON public.invoices USING btree (status, due_date);

CREATE INDEX invoices_tenant_id_created_at_index ON public.invoices USING btree (tenant_id, created_at);

CREATE INDEX invoices_tenant_id_index ON public.invoices USING btree (tenant_id);

CREATE INDEX job_applicants_status_index ON public.job_applicants USING btree (status);

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);

CREATE INDEX jobs_queue_reserved_at_index ON public.jobs USING btree (queue, reserved_at);

CREATE INDEX journal_entries_branch_id_index ON public.journal_entries USING btree (branch_id);

CREATE INDEX journal_entries_created_at_index ON public.journal_entries USING btree (created_at);

CREATE INDEX journal_entries_entry_date_index ON public.journal_entries USING btree (entry_date);

CREATE INDEX journal_entries_entry_number_index ON public.journal_entries USING btree (entry_number);

CREATE INDEX journal_entries_entry_type_index ON public.journal_entries USING btree (entry_type);

CREATE INDEX journal_entries_fiscal_period_id_status_index ON public.journal_entries USING btree (fiscal_period_id, status);

CREATE INDEX journal_entries_reference_type_reference_id_index ON public.journal_entries USING btree (reference_type, reference_id);

CREATE INDEX journal_entries_status_entry_date_index ON public.journal_entries USING btree (status, entry_date);

CREATE INDEX journal_entries_tenant_id_created_at_index ON public.journal_entries USING btree (tenant_id, created_at);

CREATE INDEX journal_entries_tenant_id_index ON public.journal_entries USING btree (tenant_id);

CREATE INDEX journal_entry_lines_account_id_index ON public.journal_entry_lines USING btree (account_id);

CREATE INDEX journal_entry_lines_account_id_journal_entry_id_index ON public.journal_entry_lines USING btree (account_id, journal_entry_id);

CREATE INDEX journal_entry_lines_branch_id_journal_entry_id_index ON public.journal_entry_lines USING btree (branch_id, journal_entry_id);

CREATE INDEX journal_entry_lines_client_id_index ON public.journal_entry_lines USING btree (client_id);

CREATE INDEX journal_entry_lines_cost_center_id_index ON public.journal_entry_lines USING btree (cost_center_id);

CREATE INDEX journal_entry_lines_journal_entry_id_line_order_index ON public.journal_entry_lines USING btree (journal_entry_id, line_order);

CREATE INDEX journal_entry_lines_supplier_id_index ON public.journal_entry_lines USING btree (supplier_id);

CREATE INDEX journal_entry_lines_tenant_id_index ON public.journal_entry_lines USING btree (tenant_id);

CREATE INDEX kpi_measurements_kpi_id_index ON public.kpi_measurements USING btree (kpi_id);

CREATE INDEX kpi_measurements_kpi_period_id_index ON public.kpi_measurements USING btree (kpi_period_id);

CREATE INDEX kpi_measurements_measured_at_index ON public.kpi_measurements USING btree (measured_at);

CREATE INDEX kpi_measurements_tenant_id_index ON public.kpi_measurements USING btree (tenant_id);

CREATE INDEX kpi_periods_kpi_id_index ON public.kpi_periods USING btree (kpi_id);

CREATE INDEX kpi_periods_start_date_end_date_index ON public.kpi_periods USING btree (start_date, end_date);

CREATE INDEX kpi_periods_tenant_id_index ON public.kpi_periods USING btree (tenant_id);

CREATE INDEX kpi_tasks_is_completed_index ON public.kpi_tasks USING btree (is_completed);

CREATE INDEX kpi_tasks_kpi_id_index ON public.kpi_tasks USING btree (kpi_id);

CREATE INDEX kpi_tasks_task_id_index ON public.kpi_tasks USING btree (task_id);

CREATE INDEX kpi_tasks_tenant_id_index ON public.kpi_tasks USING btree (tenant_id);

CREATE INDEX kpis_department_id_index ON public.kpis USING btree (department_id);

CREATE INDEX kpis_is_active_index ON public.kpis USING btree (is_active);

CREATE INDEX kpis_tenant_id_index ON public.kpis USING btree (tenant_id);

CREATE INDEX lead_statuses_pipeline_id_index ON public.lead_statuses USING btree (pipeline_id);

CREATE INDEX leave_balances_tenant_id_index ON public.leave_balances USING btree (tenant_id);

CREATE INDEX leave_balances_user_id_year_index ON public.leave_balances USING btree (user_id, year);

CREATE INDEX leave_types_tenant_id_index ON public.leave_types USING btree (tenant_id);

CREATE INDEX leaves_start_date_end_date_index ON public.leaves USING btree (start_date, end_date);

CREATE INDEX leaves_start_date_index ON public.leaves USING btree (start_date);

CREATE INDEX leaves_status_index ON public.leaves USING btree (status);

CREATE INDEX leaves_tenant_id_index ON public.leaves USING btree (tenant_id);

CREATE INDEX leaves_user_id_status_index ON public.leaves USING btree (user_id, status);

CREATE INDEX liabilities_cost_center_id_index ON public.liabilities USING btree (cost_center_id);

CREATE INDEX liabilities_due_date_index ON public.liabilities USING btree (due_date);

CREATE INDEX liabilities_tenant_id_index ON public.liabilities USING btree (tenant_id);

CREATE INDEX liabilities_type_index ON public.liabilities USING btree (type);

CREATE INDEX liability_payments_liability_id_child_index ON public.liability_payments USING btree (liability_id);

CREATE INDEX liability_payments_tenant_id_index ON public.liability_payments USING btree (tenant_id);

CREATE INDEX medical_insurance_plans_tenant_id_index ON public.medical_insurance_plans USING btree (tenant_id);

CREATE INDEX notifications_notifiable_created_at_index ON public.notifications USING btree (notifiable_type, notifiable_id, created_at);

CREATE INDEX notifications_notifiable_read_at_index ON public.notifications USING btree (notifiable_type, notifiable_id, read_at);

CREATE INDEX notifications_notifiable_type_notifiable_id_index ON public.notifications USING btree (notifiable_type, notifiable_id);

CREATE INDEX notifications_read_at_index ON public.notifications USING btree (read_at);

CREATE INDEX observability_error_logs_error_type_index ON public.observability_error_logs USING btree (error_type);

CREATE INDEX observability_error_logs_resolved_index ON public.observability_error_logs USING btree (resolved);

CREATE INDEX observability_error_logs_route_index ON public.observability_error_logs USING btree (route);

CREATE INDEX observability_error_logs_severity_index ON public.observability_error_logs USING btree (severity);

CREATE INDEX observability_error_logs_user_id_index ON public.observability_error_logs USING btree (user_id);

CREATE INDEX observability_metrics_snapshots_measured_at_index ON public.observability_metrics_snapshots USING btree (measured_at);

CREATE INDEX observability_metrics_snapshots_metric_key_index ON public.observability_metrics_snapshots USING btree (metric_key);

CREATE INDEX observability_system_alerts_acknowledged_index ON public.observability_system_alerts USING btree (acknowledged);

CREATE INDEX observability_system_alerts_severity_index ON public.observability_system_alerts USING btree (severity);

CREATE INDEX observability_system_alerts_type_index ON public.observability_system_alerts USING btree (type);

CREATE INDEX overtime_requests_tenant_id_index ON public.overtime_requests USING btree (tenant_id);

CREATE INDEX payments_bank_account_id_status_index ON public.payments USING btree (bank_account_id, status);

CREATE INDEX payments_client_id_status_index ON public.payments USING btree (client_id, status);

CREATE INDEX payments_cost_center_id_index ON public.payments USING btree (cost_center_id);

CREATE INDEX payments_counter_account_id_index ON public.payments USING btree (counter_account_id);

CREATE INDEX payments_custody_id_index ON public.payments USING btree (custody_id);

CREATE INDEX payments_fiscal_period_id_index ON public.payments USING btree (fiscal_period_id);

CREATE INDEX payments_fiscal_period_id_status_index ON public.payments USING btree (fiscal_period_id, status);

CREATE INDEX payments_invoice_id_status_index ON public.payments USING btree (invoice_id, status);

CREATE INDEX payments_payment_date_index ON public.payments USING btree (payment_date);

CREATE INDEX payments_payment_method_status_index ON public.payments USING btree (payment_method, status);

CREATE INDEX payments_status_payment_date_index ON public.payments USING btree (status, payment_date);

CREATE INDEX payments_tenant_id_created_at_index ON public.payments USING btree (tenant_id, created_at);

CREATE INDEX payments_tenant_id_index ON public.payments USING btree (tenant_id);

CREATE INDEX payroll_schema_tenant_id_index ON public.payroll_schema USING btree (tenant_id);

CREATE INDEX penalties_user_id_child_index ON public.penalties USING btree (user_id);

CREATE INDEX permission_requests_start_date_end_date_index ON public.permission_requests USING btree (start_date, end_date);

CREATE INDEX permission_requests_tenant_id_index ON public.permission_requests USING btree (tenant_id);

CREATE INDEX permission_requests_user_id_status_index ON public.permission_requests USING btree (user_id, status);

CREATE INDEX permissions_is_active_index ON public.permissions USING btree (is_active);

CREATE INDEX permissions_module_index ON public.permissions USING btree (module);

CREATE INDEX permissions_slug_index ON public.permissions USING btree (slug);

CREATE INDEX permissions_tenant_id_index ON public.permissions USING btree (tenant_id);

CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id, id);

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);

CREATE INDEX petty_cashes_category_index ON public.petty_cashes USING btree (category);

CREATE INDEX petty_cashes_cost_center_id_index ON public.petty_cashes USING btree (cost_center_id);

CREATE INDEX petty_cashes_employee_name_status_index ON public.petty_cashes USING btree (employee_name, status);

CREATE INDEX petty_cashes_expense_date_status_index ON public.petty_cashes USING btree (expense_date, status);

CREATE INDEX petty_cashes_project_id_child_index ON public.petty_cashes USING btree (project_id);

CREATE INDEX petty_cashes_tenant_id_index ON public.petty_cashes USING btree (tenant_id);

CREATE INDEX platform_brands_is_default_index ON public.platform_brands USING btree (is_default);

CREATE INDEX price_quotes_client_id_status_index ON public.price_quotes USING btree (client_id, status);

CREATE INDEX price_quotes_created_by_index ON public.price_quotes USING btree (created_by);

CREATE INDEX price_quotes_import_source_import_legacy_id_index ON public.price_quotes USING btree (import_source, import_legacy_id);

CREATE INDEX price_quotes_status_quote_date_index ON public.price_quotes USING btree (status, quote_date);

CREATE INDEX price_quotes_tenant_id_index ON public.price_quotes USING btree (tenant_id);

CREATE INDEX progress_claims_client_id_index ON public.progress_claims USING btree (client_id);

CREATE INDEX progress_claims_direction_status_index ON public.progress_claims USING btree (direction, status);

CREATE INDEX progress_claims_project_id_index ON public.progress_claims USING btree (project_id);

CREATE INDEX progress_claims_supplier_id_index ON public.progress_claims USING btree (supplier_id);

CREATE INDEX progress_claims_tenant_id_index ON public.progress_claims USING btree (tenant_id);

CREATE INDEX project_attachments_project_id_index ON public.project_attachments USING btree (project_id);

CREATE INDEX project_attachments_tenant_id_index ON public.project_attachments USING btree (tenant_id);

CREATE INDEX project_boqs_project_id_child_index ON public.project_boqs USING btree (project_id);

CREATE INDEX project_boqs_tenant_id_index ON public.project_boqs USING btree (tenant_id);

CREATE INDEX project_chat_messages_project_id_created_at_index ON public.project_chat_messages USING btree (project_id, created_at);

CREATE INDEX project_chat_messages_project_id_id_index ON public.project_chat_messages USING btree (project_id, id);

CREATE INDEX project_design_stages_tenant_id_index ON public.project_design_stages USING btree (tenant_id);

CREATE INDEX projects_branch_id_code_index ON public.projects USING btree (branch_id, code);

CREATE INDEX projects_city_index ON public.projects USING btree (city);

CREATE INDEX projects_client_id_index ON public.projects USING btree (client_id);

CREATE INDEX projects_client_id_status_index ON public.projects USING btree (client_id, status);

CREATE INDEX projects_created_at_index ON public.projects USING btree (created_at);

CREATE INDEX projects_government_entity_index ON public.projects USING btree (government_entity);

CREATE INDEX projects_project_manager_id_created_at_index ON public.projects USING btree (project_manager_id, created_at);

CREATE INDEX projects_start_date_end_date_index ON public.projects USING btree (start_date, end_date);

CREATE INDEX projects_status_created_at_index ON public.projects USING btree (status, created_at);

CREATE INDEX projects_status_index ON public.projects USING btree (status);

CREATE INDEX projects_tenant_id_created_at_index ON public.projects USING btree (tenant_id, created_at);

CREATE INDEX projects_tenant_id_index ON public.projects USING btree (tenant_id);

CREATE INDEX proposals_client_id_status_index ON public.proposals USING btree (client_id, status);

CREATE INDEX proposals_created_by_index ON public.proposals USING btree (created_by);

CREATE INDEX proposals_status_proposal_date_index ON public.proposals USING btree (status, proposal_date);

CREATE INDEX proposals_tenant_id_created_at_index ON public.proposals USING btree (tenant_id, created_at);

CREATE INDEX proposals_tenant_id_index ON public.proposals USING btree (tenant_id);

CREATE INDEX push_subscriptions_subscribable_morph_idx ON public.push_subscriptions USING btree (subscribable_type, subscribable_id);

CREATE INDEX qr_codes_status_index ON public.qr_codes USING btree (status);

CREATE INDEX qr_codes_tenant_id_index ON public.qr_codes USING btree (tenant_id);

CREATE INDEX qr_codes_type_index ON public.qr_codes USING btree (type);

CREATE INDEX qr_codes_user_id_status_index ON public.qr_codes USING btree (user_id, status);

CREATE INDEX reconciliations_entity_type_entity_id_index ON public.reconciliations USING btree (entity_type, entity_id);

CREATE INDEX reconciliations_reconciliation_date_status_index ON public.reconciliations USING btree (reconciliation_date, status);

CREATE INDEX reconciliations_tenant_id_index ON public.reconciliations USING btree (tenant_id);

CREATE INDEX request_approvals_approvable_type_approvable_id_index ON public.request_approvals USING btree (approvable_type, approvable_id);

CREATE INDEX request_approvals_approval_level_action_index ON public.request_approvals USING btree (approval_level, action);

CREATE INDEX request_approvals_tenant_id_index ON public.request_approvals USING btree (tenant_id);

CREATE INDEX resource_articles_status_published_at_index ON public.resource_articles USING btree (status, published_at);

CREATE INDEX roadmap_milestones_roadmap_id_index ON public.roadmap_milestones USING btree (roadmap_id);

CREATE INDEX roadmap_milestones_status_index ON public.roadmap_milestones USING btree (status);

CREATE INDEX roadmap_milestones_tenant_id_index ON public.roadmap_milestones USING btree (tenant_id);

CREATE INDEX roadmap_phases_roadmap_id_index ON public.roadmap_phases USING btree (roadmap_id);

CREATE INDEX roadmap_phases_roadmap_id_order_index ON public.roadmap_phases USING btree (roadmap_id, "order");

CREATE INDEX roadmap_phases_status_index ON public.roadmap_phases USING btree (status);

CREATE INDEX roadmap_phases_tenant_id_index ON public.roadmap_phases USING btree (tenant_id);

CREATE INDEX roadmap_task_assignees_roadmap_task_id_index ON public.roadmap_task_assignees USING btree (roadmap_task_id);

CREATE INDEX roadmap_task_assignees_tenant_id_index ON public.roadmap_task_assignees USING btree (tenant_id);

CREATE INDEX roadmap_task_assignees_user_id_index ON public.roadmap_task_assignees USING btree (user_id);

CREATE INDEX roadmap_tasks_parent_task_id_index ON public.roadmap_tasks USING btree (parent_task_id);

CREATE INDEX roadmap_tasks_phase_id_index ON public.roadmap_tasks USING btree (phase_id);

CREATE INDEX roadmap_tasks_phase_id_order_index ON public.roadmap_tasks USING btree (phase_id, "order");

CREATE INDEX roadmap_tasks_priority_index ON public.roadmap_tasks USING btree (priority);

CREATE INDEX roadmap_tasks_roadmap_id_index ON public.roadmap_tasks USING btree (roadmap_id);

CREATE INDEX roadmap_tasks_roadmap_id_order_index ON public.roadmap_tasks USING btree (roadmap_id, "order");

CREATE INDEX roadmap_tasks_status_index ON public.roadmap_tasks USING btree (status);

CREATE INDEX roadmap_tasks_tenant_id_index ON public.roadmap_tasks USING btree (tenant_id);

CREATE INDEX roadmaps_project_id_index ON public.roadmaps USING btree (project_id);

CREATE INDEX roadmaps_status_index ON public.roadmaps USING btree (status);

CREATE INDEX roadmaps_tenant_id_index ON public.roadmaps USING btree (tenant_id);

CREATE INDEX role_permission_permission_id_index ON public.role_permission USING btree (permission_id);

CREATE INDEX role_permission_role_id_index ON public.role_permission USING btree (role_id);

CREATE INDEX roles_is_active_index ON public.roles USING btree (is_active);

CREATE INDEX roles_slug_index ON public.roles USING btree (slug);

CREATE INDEX roles_tenant_id_index ON public.roles USING btree (tenant_id);

CREATE INDEX salaries_fiscal_period_id_status_index ON public.salaries USING btree (fiscal_period_id, status);

CREATE INDEX salaries_status_index ON public.salaries USING btree (status);

CREATE INDEX salaries_tenant_id_index ON public.salaries USING btree (tenant_id);

CREATE INDEX salaries_user_id_year_month_index ON public.salaries USING btree (user_id, year, month);

CREATE INDEX salary_adjustment_requests_group_id_index ON public.salary_adjustment_requests USING btree (group_id);

CREATE INDEX salary_adjustment_requests_tenant_id_index ON public.salary_adjustment_requests USING btree (tenant_id);

CREATE INDEX salary_adjustment_requests_user_id_year_month_status_index ON public.salary_adjustment_requests USING btree (user_id, year, month, status);

CREATE INDEX salary_advance_requests_status_created_at_index ON public.salary_advance_requests USING btree (status, created_at);

CREATE INDEX salary_advance_requests_tenant_id_index ON public.salary_advance_requests USING btree (tenant_id);

CREATE INDEX salary_advance_requests_user_id_status_index ON public.salary_advance_requests USING btree (user_id, status);

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);

CREATE INDEX sessions_user_id_last_activity_index ON public.sessions USING btree (user_id, last_activity);

CREATE INDEX settlement_entries_client_file_id_entry_date_index ON public.settlement_entries USING btree (client_file_id, entry_date);

CREATE INDEX settlement_entries_tenant_id_index ON public.settlement_entries USING btree (tenant_id);

CREATE INDEX shifts_tenant_id_index ON public.shifts USING btree (tenant_id);

CREATE INDEX short_leave_requests_status_created_at_index ON public.short_leave_requests USING btree (status, created_at);

CREATE INDEX short_leave_requests_tenant_id_index ON public.short_leave_requests USING btree (tenant_id);

CREATE INDEX short_leave_requests_user_id_date_index ON public.short_leave_requests USING btree (user_id, date);

CREATE INDEX stock_count_lines_stock_count_id_child_index ON public.stock_count_lines USING btree (stock_count_id);

CREATE INDEX stock_counts_tenant_id_index ON public.stock_counts USING btree (tenant_id);

CREATE INDEX stock_movements_client_id_index ON public.stock_movements USING btree (client_id);

CREATE INDEX stock_movements_item_id_movement_date_index ON public.stock_movements USING btree (item_id, movement_date);

CREATE INDEX stock_movements_tenant_id_created_at_index ON public.stock_movements USING btree (tenant_id, created_at);

CREATE INDEX stock_movements_tenant_id_index ON public.stock_movements USING btree (tenant_id);

CREATE INDEX stock_movements_type_index ON public.stock_movements USING btree (type);

CREATE INDEX stock_movements_warehouse_id_movement_date_index ON public.stock_movements USING btree (warehouse_id, movement_date);

CREATE INDEX supplier_invoices_cost_center_id_index ON public.supplier_invoices USING btree (cost_center_id);

CREATE INDEX supplier_invoices_due_date_index ON public.supplier_invoices USING btree (due_date);

CREATE INDEX supplier_invoices_supplier_id_index ON public.supplier_invoices USING btree (supplier_id);

CREATE INDEX supplier_invoices_supply_order_id_index ON public.supplier_invoices USING btree (supply_order_id);

CREATE INDEX supplier_invoices_tenant_id_index ON public.supplier_invoices USING btree (tenant_id);

CREATE INDEX supplier_payments_cost_center_id_index ON public.supplier_payments USING btree (cost_center_id);

CREATE INDEX supplier_payments_project_id_index ON public.supplier_payments USING btree (project_id);

CREATE INDEX supplier_payments_supplier_id_index ON public.supplier_payments USING btree (supplier_id);

CREATE INDEX supplier_payments_tenant_id_index ON public.supplier_payments USING btree (tenant_id);

CREATE INDEX suppliers_kind_index ON public.suppliers USING btree (kind);

CREATE INDEX suppliers_tenant_id_index ON public.suppliers USING btree (tenant_id);

CREATE INDEX supply_orders_client_id_child_index ON public.supply_orders USING btree (client_id);

CREATE INDEX tags_name_index ON public.tags USING btree (name);

CREATE INDEX tags_tenant_id_index ON public.tags USING btree (tenant_id);

CREATE INDEX task_activities_action_index ON public.task_activities USING btree (action);

CREATE INDEX task_activities_created_at_index ON public.task_activities USING btree (created_at);

CREATE INDEX task_activities_task_id_index ON public.task_activities USING btree (task_id);

CREATE INDEX task_activities_tenant_id_index ON public.task_activities USING btree (tenant_id);

CREATE INDEX task_activities_user_id_index ON public.task_activities USING btree (user_id);

CREATE INDEX task_attachments_mime_type_index ON public.task_attachments USING btree (mime_type);

CREATE INDEX task_attachments_task_id_index ON public.task_attachments USING btree (task_id);

CREATE INDEX task_attachments_tenant_id_index ON public.task_attachments USING btree (tenant_id);

CREATE INDEX task_attachments_uploaded_by_index ON public.task_attachments USING btree (uploaded_by);

CREATE INDEX task_comment_attachments_task_comment_id_index ON public.task_comment_attachments USING btree (task_comment_id);

CREATE INDEX task_comment_attachments_tenant_id_index ON public.task_comment_attachments USING btree (tenant_id);

CREATE INDEX task_comments_created_at_index ON public.task_comments USING btree (created_at);

CREATE INDEX task_comments_task_id_index ON public.task_comments USING btree (task_id);

CREATE INDEX task_comments_tenant_id_index ON public.task_comments USING btree (tenant_id);

CREATE INDEX task_comments_user_id_index ON public.task_comments USING btree (user_id);

CREATE INDEX task_dependencies_created_by_index ON public.task_dependencies USING btree (created_by);

CREATE INDEX task_dependencies_depends_on_task_id_index ON public.task_dependencies USING btree (depends_on_task_id);

CREATE INDEX task_dependencies_task_id_index ON public.task_dependencies USING btree (task_id);

CREATE INDEX task_dependencies_tenant_id_index ON public.task_dependencies USING btree (tenant_id);

CREATE INDEX task_subtask_attachments_mime_type_index ON public.task_subtask_attachments USING btree (mime_type);

CREATE INDEX task_subtask_attachments_task_subtask_id_index ON public.task_subtask_attachments USING btree (task_subtask_id);

CREATE INDEX task_subtask_attachments_uploaded_by_index ON public.task_subtask_attachments USING btree (uploaded_by);

CREATE INDEX task_subtasks_assigned_to_index ON public.task_subtasks USING btree (assigned_to);

CREATE INDEX task_subtasks_created_by_index ON public.task_subtasks USING btree (created_by);

CREATE INDEX task_subtasks_task_id_index ON public.task_subtasks USING btree (task_id);

CREATE INDEX task_subtasks_task_id_order_index_index ON public.task_subtasks USING btree (task_id, order_index);

CREATE INDEX task_subtasks_tenant_id_index ON public.task_subtasks USING btree (tenant_id);

CREATE INDEX task_tag_tag_id_index ON public.task_tag USING btree (tag_id);

CREATE INDEX task_tag_task_id_index ON public.task_tag USING btree (task_id);

CREATE INDEX tasks_assigned_to_index ON public.tasks USING btree (assigned_to);

CREATE INDEX tasks_created_at_index ON public.tasks USING btree (created_at);

CREATE INDEX tasks_priority_index ON public.tasks USING btree (priority);

CREATE INDEX tasks_project_id_created_at_index ON public.tasks USING btree (project_id, created_at);

CREATE INDEX tasks_project_id_index ON public.tasks USING btree (project_id);

CREATE INDEX tasks_project_id_status_index ON public.tasks USING btree (project_id, status);

CREATE INDEX tasks_status_created_at_index ON public.tasks USING btree (status, created_at);

CREATE INDEX tasks_status_index ON public.tasks USING btree (status);

CREATE INDEX tasks_status_updated_at_index ON public.tasks USING btree (status, updated_at);

CREATE INDEX tasks_tenant_id_created_at_index ON public.tasks USING btree (tenant_id, created_at);

CREATE INDEX tasks_tenant_id_index ON public.tasks USING btree (tenant_id);

CREATE INDEX tenant_role_work_counters_tenant_id_index ON public.tenant_role_work_counters USING btree (tenant_id);

CREATE INDEX tenant_role_work_counters_tenant_id_role_key_index ON public.tenant_role_work_counters USING btree (tenant_id, role_key);

CREATE INDEX tenant_work_counters_tenant_id_index ON public.tenant_work_counters USING btree (tenant_id);

CREATE INDEX tenants_slug_index ON public.tenants USING btree (slug);

CREATE INDEX tenants_status_index ON public.tenants USING btree (status);

CREATE INDEX ticket_messages_tenant_id_index ON public.ticket_messages USING btree (tenant_id);

CREATE INDEX ticket_messages_ticket_id_created_at_index ON public.ticket_messages USING btree (ticket_id, created_at);

CREATE INDEX ticket_messages_ticket_id_index ON public.ticket_messages USING btree (ticket_id);

CREATE INDEX tickets_assigned_to_index ON public.tickets USING btree (assigned_to);

CREATE INDEX tickets_requester_id_index ON public.tickets USING btree (requester_id);

CREATE INDEX tickets_status_priority_index ON public.tickets USING btree (status, priority);

CREATE INDEX tickets_tenant_id_created_at_index ON public.tickets USING btree (tenant_id, created_at);

CREATE INDEX tickets_tenant_id_index ON public.tickets USING btree (tenant_id);

CREATE INDEX timesheets_date_index ON public.timesheets USING btree (date);

CREATE INDEX timesheets_project_id_index ON public.timesheets USING btree (project_id);

CREATE INDEX timesheets_status_index ON public.timesheets USING btree (status);

CREATE INDEX timesheets_task_id_index ON public.timesheets USING btree (task_id);

CREATE INDEX timesheets_tenant_id_index ON public.timesheets USING btree (tenant_id);

CREATE INDEX timesheets_user_id_index ON public.timesheets USING btree (user_id);

CREATE INDEX timesheets_user_id_status_index ON public.timesheets USING btree (user_id, status);

CREATE INDEX trip_section_fields_tenant_id_index ON public.trip_section_fields USING btree (tenant_id);

CREATE INDEX trip_sections_tenant_id_index ON public.trip_sections USING btree (tenant_id);

CREATE INDEX trips_tenant_id_index ON public.trips USING btree (tenant_id);

CREATE INDEX user_invites_email_index ON public.user_invites USING btree (email);

CREATE INDEX user_invites_tenant_id_index ON public.user_invites USING btree (tenant_id);

CREATE INDEX user_permission_overrides_tenant_id_index ON public.user_permission_overrides USING btree (tenant_id);

CREATE INDEX user_permission_overrides_user_id_index ON public.user_permission_overrides USING btree (user_id);

CREATE INDEX user_role_role_id_index ON public.user_role USING btree (role_id);

CREATE INDEX user_role_user_id_index ON public.user_role USING btree (user_id);

CREATE INDEX user_security_events_session_id_index ON public.user_security_events USING btree (session_id);

CREATE INDEX user_security_events_user_id_created_at_index ON public.user_security_events USING btree (user_id, created_at);

CREATE INDEX user_security_profiles_last_login_at_index ON public.user_security_profiles USING btree (last_login_at);

CREATE INDEX user_security_profiles_last_login_country_index ON public.user_security_profiles USING btree (last_login_country);

CREATE INDEX user_sessions_expires_at_index ON public.user_sessions USING btree (expires_at);

CREATE INDEX user_sessions_last_seen_at_index ON public.user_sessions USING btree (last_seen_at);

CREATE INDEX user_sessions_user_id_last_seen_at_index ON public.user_sessions USING btree (user_id, last_seen_at);

CREATE INDEX users_department_id_status_index ON public.users USING btree (department_id, status);

CREATE INDEX users_medical_plan_id_index ON public.users USING btree (medical_plan_id);

CREATE INDEX users_role_index ON public.users USING btree (role);

CREATE INDEX users_role_status_index ON public.users USING btree (role, status);

CREATE INDEX users_status_index ON public.users USING btree (status);

CREATE INDEX users_tenant_id_created_at_index ON public.users USING btree (tenant_id, created_at);

CREATE INDEX users_tenant_id_index ON public.users USING btree (tenant_id);

CREATE INDEX users_work_site_id_index ON public.users USING btree (work_site_id);

CREATE INDEX vehicles_tenant_id_index ON public.vehicles USING btree (tenant_id);

CREATE INDEX vouchers_book_number_index ON public.vouchers USING btree (book_number);

CREATE INDEX vouchers_tenant_id_index ON public.vouchers USING btree (tenant_id);

CREATE INDEX warehouses_client_id_index ON public.warehouses USING btree (client_id);

CREATE INDEX warehouses_tenant_id_index ON public.warehouses USING btree (tenant_id);

CREATE INDEX work_sites_project_id_index ON public.work_sites USING btree (project_id);

CREATE INDEX workflow_stages_client_id_index ON public.workflow_stages USING btree (client_id);

CREATE CONSTRAINT TRIGGER posted_entry_is_balanced AFTER INSERT OR UPDATE OF status ON public.journal_entries DEFERRABLE INITIALLY DEFERRED FOR EACH ROW WHEN (((new.status)::text = 'posted'::text)) EXECUTE FUNCTION public.check_posted_entry();

CREATE CONSTRAINT TRIGGER posted_lines_are_balanced AFTER INSERT OR DELETE OR UPDATE OF debit_amount, credit_amount, journal_entry_id ON public.journal_entry_lines DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION public.check_posted_entry();

ALTER TABLE ONLY public.account_analyses
    ADD CONSTRAINT account_analyses_account_id_foreign FOREIGN KEY (account_id) REFERENCES public.chart_of_accounts(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.account_analyses
    ADD CONSTRAINT account_analyses_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.account_analyses(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.account_balances
    ADD CONSTRAINT account_balances_account_id_foreign FOREIGN KEY (account_id) REFERENCES public.chart_of_accounts(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.account_balances
    ADD CONSTRAINT account_balances_fiscal_period_id_foreign FOREIGN KEY (fiscal_period_id) REFERENCES public.fiscal_periods(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.account_balances
    ADD CONSTRAINT account_balances_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.api_refresh_tokens
    ADD CONSTRAINT api_refresh_tokens_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.appreciations
    ADD CONSTRAINT appreciations_award_type_id_foreign FOREIGN KEY (award_type_id) REFERENCES public.award_types(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.appreciations
    ADD CONSTRAINT appreciations_awarded_by_foreign FOREIGN KEY (awarded_by) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.appreciations
    ADD CONSTRAINT appreciations_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.appreciations
    ADD CONSTRAINT appreciations_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.article_leads
    ADD CONSTRAINT article_leads_resource_article_id_foreign FOREIGN KEY (resource_article_id) REFERENCES public.resource_articles(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.asset_additions
    ADD CONSTRAINT asset_additions_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES public.assets(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.asset_additions
    ADD CONSTRAINT asset_additions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.asset_custody_logs
    ADD CONSTRAINT asset_custody_logs_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES public.assets(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.asset_custody_logs
    ADD CONSTRAINT asset_custody_logs_performed_by_foreign FOREIGN KEY (performed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.asset_custody_logs
    ADD CONSTRAINT asset_custody_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.asset_depreciations
    ADD CONSTRAINT asset_depreciations_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES public.assets(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.assets
    ADD CONSTRAINT assets_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.assets
    ADD CONSTRAINT assets_inventory_item_id_foreign FOREIGN KEY (inventory_item_id) REFERENCES public.inventory_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.assets
    ADD CONSTRAINT assets_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.attendance_logs
    ADD CONSTRAINT attendance_logs_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.attendance_logs
    ADD CONSTRAINT attendance_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.attendance_requests
    ADD CONSTRAINT attendance_requests_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.attendance_requests
    ADD CONSTRAINT attendance_requests_attendance_id_foreign FOREIGN KEY (attendance_id) REFERENCES public.attendances(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.attendance_requests
    ADD CONSTRAINT attendance_requests_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.attendance_requests
    ADD CONSTRAINT attendance_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.attendances
    ADD CONSTRAINT attendances_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.attendances
    ADD CONSTRAINT attendances_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.auth_audit_logs
    ADD CONSTRAINT auth_audit_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.autonomous_system_alerts
    ADD CONSTRAINT autonomous_system_alerts_resolved_by_foreign FOREIGN KEY (resolved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.autonomous_system_repair_logs
    ADD CONSTRAINT autonomous_system_repair_logs_triggered_by_alert_id_foreign FOREIGN KEY (triggered_by_alert_id) REFERENCES public.autonomous_system_alerts(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.award_types
    ADD CONSTRAINT award_types_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.bank_accounts
    ADD CONSTRAINT bank_accounts_account_id_foreign FOREIGN KEY (account_id) REFERENCES public.chart_of_accounts(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.bank_accounts
    ADD CONSTRAINT bank_accounts_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.bank_accounts
    ADD CONSTRAINT bank_accounts_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.bank_instrument_movements
    ADD CONSTRAINT bank_instrument_movements_bank_instrument_id_foreign FOREIGN KEY (bank_instrument_id) REFERENCES public.bank_instruments(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.bank_statement_lines
    ADD CONSTRAINT bank_statement_lines_reconciliation_id_foreign FOREIGN KEY (reconciliation_id) REFERENCES public.reconciliations(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.branches
    ADD CONSTRAINT branches_manager_id_foreign FOREIGN KEY (manager_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.branches
    ADD CONSTRAINT branches_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.calendar_events
    ADD CONSTRAINT calendar_events_client_document_id_foreign FOREIGN KEY (client_document_id) REFERENCES public.client_documents(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.calendar_events
    ADD CONSTRAINT calendar_events_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.calendar_events
    ADD CONSTRAINT calendar_events_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.chart_of_accounts
    ADD CONSTRAINT chart_of_accounts_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES public.branches(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.chart_of_accounts
    ADD CONSTRAINT chart_of_accounts_parent_account_id_foreign FOREIGN KEY (parent_account_id) REFERENCES public.chart_of_accounts(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.chart_of_accounts
    ADD CONSTRAINT chart_of_accounts_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_activities
    ADD CONSTRAINT client_activities_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_activities
    ADD CONSTRAINT client_activities_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_activities
    ADD CONSTRAINT client_activities_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_assignments
    ADD CONSTRAINT client_assignments_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_assignments
    ADD CONSTRAINT client_assignments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_assignments
    ADD CONSTRAINT client_assignments_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_boq_items
    ADD CONSTRAINT client_boq_items_client_boq_id_foreign FOREIGN KEY (client_boq_id) REFERENCES public.client_boqs(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_boqs
    ADD CONSTRAINT client_boqs_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_boqs
    ADD CONSTRAINT client_boqs_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_documents
    ADD CONSTRAINT client_documents_calendar_event_id_foreign FOREIGN KEY (calendar_event_id) REFERENCES public.calendar_events(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_documents
    ADD CONSTRAINT client_documents_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_documents
    ADD CONSTRAINT client_documents_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_documents
    ADD CONSTRAINT client_documents_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_documents
    ADD CONSTRAINT client_documents_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_file_invoice_payments
    ADD CONSTRAINT client_file_invoice_payments_client_file_id_foreign FOREIGN KEY (client_file_id) REFERENCES public.client_files(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_file_invoice_payments
    ADD CONSTRAINT client_file_invoice_payments_client_file_invoice_id_foreign FOREIGN KEY (client_file_invoice_id) REFERENCES public.client_file_invoices(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_file_invoice_payments
    ADD CONSTRAINT client_file_invoice_payments_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_file_invoices
    ADD CONSTRAINT client_file_invoices_client_file_id_foreign FOREIGN KEY (client_file_id) REFERENCES public.client_files(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_file_invoices
    ADD CONSTRAINT client_file_invoices_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_files
    ADD CONSTRAINT client_files_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES public.branches(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_files
    ADD CONSTRAINT client_files_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_files
    ADD CONSTRAINT client_files_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_files
    ADD CONSTRAINT client_files_honorarium_set_by_user_id_foreign FOREIGN KEY (honorarium_set_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_files
    ADD CONSTRAINT client_files_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_helpers
    ADD CONSTRAINT client_helpers_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_helpers
    ADD CONSTRAINT client_helpers_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_journey_stages
    ADD CONSTRAINT client_journey_stages_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_journey_stages
    ADD CONSTRAINT client_journey_stages_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_material_returns
    ADD CONSTRAINT client_material_returns_client_material_id_foreign FOREIGN KEY (client_material_id) REFERENCES public.client_materials(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_material_returns
    ADD CONSTRAINT client_material_returns_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_materials
    ADD CONSTRAINT client_materials_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.client_materials
    ADD CONSTRAINT client_materials_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_materials
    ADD CONSTRAINT client_materials_supply_order_id_foreign FOREIGN KEY (supply_order_id) REFERENCES public.supply_orders(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.client_materials
    ADD CONSTRAINT client_materials_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.clients
    ADD CONSTRAINT clients_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.clients
    ADD CONSTRAINT clients_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES public.branches(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.clients
    ADD CONSTRAINT clients_lead_status_id_foreign FOREIGN KEY (lead_status_id) REFERENCES public.lead_statuses(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.clients
    ADD CONSTRAINT clients_qualified_by_foreign FOREIGN KEY (qualified_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.clients
    ADD CONSTRAINT clients_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.contract_attachments
    ADD CONSTRAINT contract_attachments_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.contract_attachments
    ADD CONSTRAINT contract_attachments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.contract_attachments
    ADD CONSTRAINT contract_attachments_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.contract_payment_schedules
    ADD CONSTRAINT contract_payment_schedules_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.contract_payment_schedules
    ADD CONSTRAINT contract_payment_schedules_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.contracts
    ADD CONSTRAINT contracts_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.contracts
    ADD CONSTRAINT contracts_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.contracts
    ADD CONSTRAINT contracts_price_quote_id_foreign FOREIGN KEY (price_quote_id) REFERENCES public.price_quotes(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.contracts
    ADD CONSTRAINT contracts_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.contracts
    ADD CONSTRAINT contracts_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.credit_notes
    ADD CONSTRAINT credit_notes_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.credit_notes
    ADD CONSTRAINT credit_notes_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.credit_notes
    ADD CONSTRAINT credit_notes_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.credit_notes
    ADD CONSTRAINT credit_notes_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.credit_notes
    ADD CONSTRAINT credit_notes_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.crm_auto_assignments
    ADD CONSTRAINT crm_auto_assignments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.crm_options
    ADD CONSTRAINT crm_options_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.crm_team_user
    ADD CONSTRAINT crm_team_user_crm_team_id_foreign FOREIGN KEY (crm_team_id) REFERENCES public.crm_teams(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.crm_team_user
    ADD CONSTRAINT crm_team_user_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.crm_teams
    ADD CONSTRAINT crm_teams_leader_id_foreign FOREIGN KEY (leader_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.crm_teams
    ADD CONSTRAINT crm_teams_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_accountant_approved_by_foreign FOREIGN KEY (accountant_approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_admin_approved_by_foreign FOREIGN KEY (admin_approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_assigned_approver_id_foreign FOREIGN KEY (assigned_approver_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES public.branches(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_client_file_id_foreign FOREIGN KEY (client_file_id) REFERENCES public.client_files(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_settled_by_accountant_foreign FOREIGN KEY (settled_by_accountant) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_settled_by_manager_foreign FOREIGN KEY (settled_by_manager) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodies
    ADD CONSTRAINT custodies_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.custody_documents
    ADD CONSTRAINT custody_documents_custody_expense_id_foreign FOREIGN KEY (custody_expense_id) REFERENCES public.custody_expenses(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.custody_documents
    ADD CONSTRAINT custody_documents_custody_id_foreign FOREIGN KEY (custody_id) REFERENCES public.custodies(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.custody_documents
    ADD CONSTRAINT custody_documents_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.custody_documents
    ADD CONSTRAINT custody_documents_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custody_expenses
    ADD CONSTRAINT custody_expenses_account_id_foreign FOREIGN KEY (account_id) REFERENCES public.chart_of_accounts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.custody_expenses
    ADD CONSTRAINT custody_expenses_analysis_id_foreign FOREIGN KEY (analysis_id) REFERENCES public.account_analyses(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.custody_expenses
    ADD CONSTRAINT custody_expenses_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custody_expenses
    ADD CONSTRAINT custody_expenses_custody_id_foreign FOREIGN KEY (custody_id) REFERENCES public.custodies(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.custody_expenses
    ADD CONSTRAINT custody_expenses_government_invoice_id_foreign FOREIGN KEY (government_invoice_id) REFERENCES public.government_invoices(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custody_expenses
    ADD CONSTRAINT custody_expenses_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.custody_renewals
    ADD CONSTRAINT custody_renewals_custody_id_foreign FOREIGN KEY (custody_id) REFERENCES public.custodies(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.custody_renewals
    ADD CONSTRAINT custody_renewals_renewed_by_foreign FOREIGN KEY (renewed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custody_renewals
    ADD CONSTRAINT custody_renewals_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.daily_work_sites
    ADD CONSTRAINT daily_work_sites_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.daily_work_sites
    ADD CONSTRAINT daily_work_sites_work_site_id_foreign FOREIGN KEY (work_site_id) REFERENCES public.work_sites(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.damage_records
    ADD CONSTRAINT damage_records_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.damage_records
    ADD CONSTRAINT damage_records_item_id_foreign FOREIGN KEY (item_id) REFERENCES public.inventory_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.damage_records
    ADD CONSTRAINT damage_records_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.damage_records
    ADD CONSTRAINT damage_records_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.damage_records
    ADD CONSTRAINT damage_records_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.damage_records
    ADD CONSTRAINT damage_records_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.deals
    ADD CONSTRAINT deals_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.deals
    ADD CONSTRAINT deals_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.deals
    ADD CONSTRAINT deals_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.deals
    ADD CONSTRAINT deals_owner_id_foreign FOREIGN KEY (owner_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.deals
    ADD CONSTRAINT deals_price_quote_id_foreign FOREIGN KEY (price_quote_id) REFERENCES public.price_quotes(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.deals
    ADD CONSTRAINT deals_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.departments
    ADD CONSTRAINT departments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.designations
    ADD CONSTRAINT designations_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.designations(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.designations
    ADD CONSTRAINT designations_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.designations
    ADD CONSTRAINT designations_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.employee_documents
    ADD CONSTRAINT employee_documents_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.employee_documents
    ADD CONSTRAINT employee_documents_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.employee_performance
    ADD CONSTRAINT employee_performance_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.employee_performance
    ADD CONSTRAINT employee_performance_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.employee_performance
    ADD CONSTRAINT employee_performance_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.employee_shifts
    ADD CONSTRAINT employee_shifts_shift_id_foreign FOREIGN KEY (shift_id) REFERENCES public.shifts(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.employee_shifts
    ADD CONSTRAINT employee_shifts_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.employee_shifts
    ADD CONSTRAINT employee_shifts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.estimates
    ADD CONSTRAINT estimates_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.estimates
    ADD CONSTRAINT estimates_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.estimates
    ADD CONSTRAINT estimates_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_account_id_foreign FOREIGN KEY (account_id) REFERENCES public.chart_of_accounts(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_analysis_id_foreign FOREIGN KEY (analysis_id) REFERENCES public.account_analyses(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_bank_account_id_foreign FOREIGN KEY (bank_account_id) REFERENCES public.bank_accounts(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_department_id_foreign FOREIGN KEY (department_id) REFERENCES public.departments(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_fiscal_period_id_foreign FOREIGN KEY (fiscal_period_id) REFERENCES public.fiscal_periods(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_paid_by_foreign FOREIGN KEY (paid_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.expenses
    ADD CONSTRAINT expenses_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.fiscal_periods
    ADD CONSTRAINT fiscal_periods_closed_by_foreign FOREIGN KEY (closed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.fiscal_periods
    ADD CONSTRAINT fiscal_periods_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.government_invoices
    ADD CONSTRAINT government_invoices_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.government_invoices
    ADD CONSTRAINT government_invoices_custody_expense_id_foreign FOREIGN KEY (custody_expense_id) REFERENCES public.custody_expenses(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.government_invoices
    ADD CONSTRAINT government_invoices_custody_id_foreign FOREIGN KEY (custody_id) REFERENCES public.custodies(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.government_invoices
    ADD CONSTRAINT government_invoices_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.government_invoices
    ADD CONSTRAINT government_invoices_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.inventory_items
    ADD CONSTRAINT inventory_items_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.inventory_items
    ADD CONSTRAINT inventory_items_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.inventory_items
    ADD CONSTRAINT inventory_items_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.inventory_transactions
    ADD CONSTRAINT inventory_transactions_assigned_from_foreign FOREIGN KEY (assigned_from) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.inventory_transactions
    ADD CONSTRAINT inventory_transactions_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.inventory_transactions
    ADD CONSTRAINT inventory_transactions_item_id_foreign FOREIGN KEY (item_id) REFERENCES public.inventory_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.inventory_transactions
    ADD CONSTRAINT inventory_transactions_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.inventory_transactions
    ADD CONSTRAINT inventory_transactions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.invoice_attachments
    ADD CONSTRAINT invoice_attachments_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.invoice_attachments
    ADD CONSTRAINT invoice_attachments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.invoice_attachments
    ADD CONSTRAINT invoice_attachments_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES public.contracts(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_fiscal_period_id_foreign FOREIGN KEY (fiscal_period_id) REFERENCES public.fiscal_periods(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT invoices_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.job_applicant_status_logs
    ADD CONSTRAINT job_applicant_status_logs_applicant_id_foreign FOREIGN KEY (applicant_id) REFERENCES public.job_applicants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.job_applicant_status_logs
    ADD CONSTRAINT job_applicant_status_logs_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.job_applicant_status_logs
    ADD CONSTRAINT job_applicant_status_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.job_applicants
    ADD CONSTRAINT job_applicants_job_opening_id_foreign FOREIGN KEY (job_opening_id) REFERENCES public.job_openings(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.job_applicants
    ADD CONSTRAINT job_applicants_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.job_openings
    ADD CONSTRAINT job_openings_department_id_foreign FOREIGN KEY (department_id) REFERENCES public.departments(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.job_openings
    ADD CONSTRAINT job_openings_designation_id_foreign FOREIGN KEY (designation_id) REFERENCES public.designations(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.job_openings
    ADD CONSTRAINT job_openings_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.journal_entries
    ADD CONSTRAINT journal_entries_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.journal_entries
    ADD CONSTRAINT journal_entries_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id);

ALTER TABLE ONLY public.journal_entries
    ADD CONSTRAINT journal_entries_fiscal_period_id_foreign FOREIGN KEY (fiscal_period_id) REFERENCES public.fiscal_periods(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.journal_entries
    ADD CONSTRAINT journal_entries_posted_by_foreign FOREIGN KEY (posted_by) REFERENCES public.users(id);

ALTER TABLE ONLY public.journal_entries
    ADD CONSTRAINT journal_entries_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.journal_entry_lines
    ADD CONSTRAINT journal_entry_lines_account_id_foreign FOREIGN KEY (account_id) REFERENCES public.chart_of_accounts(id);

ALTER TABLE ONLY public.journal_entry_lines
    ADD CONSTRAINT journal_entry_lines_analysis_id_foreign FOREIGN KEY (analysis_id) REFERENCES public.account_analyses(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.journal_entry_lines
    ADD CONSTRAINT journal_entry_lines_journal_entry_id_foreign FOREIGN KEY (journal_entry_id) REFERENCES public.journal_entries(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.journal_entry_lines
    ADD CONSTRAINT journal_entry_lines_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpi_measurements
    ADD CONSTRAINT kpi_measurements_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.kpi_measurements
    ADD CONSTRAINT kpi_measurements_kpi_id_foreign FOREIGN KEY (kpi_id) REFERENCES public.kpis(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpi_measurements
    ADD CONSTRAINT kpi_measurements_kpi_period_id_foreign FOREIGN KEY (kpi_period_id) REFERENCES public.kpi_periods(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.kpi_measurements
    ADD CONSTRAINT kpi_measurements_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpi_periods
    ADD CONSTRAINT kpi_periods_kpi_id_foreign FOREIGN KEY (kpi_id) REFERENCES public.kpis(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpi_periods
    ADD CONSTRAINT kpi_periods_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpi_tasks
    ADD CONSTRAINT kpi_tasks_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.kpi_tasks
    ADD CONSTRAINT kpi_tasks_kpi_id_foreign FOREIGN KEY (kpi_id) REFERENCES public.kpis(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpi_tasks
    ADD CONSTRAINT kpi_tasks_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpi_tasks
    ADD CONSTRAINT kpi_tasks_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpis
    ADD CONSTRAINT kpis_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.kpis
    ADD CONSTRAINT kpis_department_id_foreign FOREIGN KEY (department_id) REFERENCES public.departments(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.kpis
    ADD CONSTRAINT kpis_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.lead_pipelines
    ADD CONSTRAINT lead_pipelines_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.lead_statuses
    ADD CONSTRAINT lead_statuses_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.lead_sub_statuses
    ADD CONSTRAINT lead_sub_statuses_lead_status_id_foreign FOREIGN KEY (lead_status_id) REFERENCES public.lead_statuses(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.lead_sub_statuses
    ADD CONSTRAINT lead_sub_statuses_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.leave_balances
    ADD CONSTRAINT leave_balances_leave_type_id_foreign FOREIGN KEY (leave_type_id) REFERENCES public.leave_types(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.leave_balances
    ADD CONSTRAINT leave_balances_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.leave_balances
    ADD CONSTRAINT leave_balances_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.leave_types
    ADD CONSTRAINT leave_types_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.leaves
    ADD CONSTRAINT leaves_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.leaves
    ADD CONSTRAINT leaves_leave_type_id_foreign FOREIGN KEY (leave_type_id) REFERENCES public.leave_types(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.leaves
    ADD CONSTRAINT leaves_manager_approved_by_foreign FOREIGN KEY (manager_approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.leaves
    ADD CONSTRAINT leaves_replaces_leave_id_foreign FOREIGN KEY (replaces_leave_id) REFERENCES public.leaves(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.leaves
    ADD CONSTRAINT leaves_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.leaves
    ADD CONSTRAINT leaves_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.liability_payments
    ADD CONSTRAINT liability_payments_liability_id_foreign FOREIGN KEY (liability_id) REFERENCES public.liabilities(id);

ALTER TABLE ONLY public.overtime_requests
    ADD CONSTRAINT overtime_requests_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.overtime_requests
    ADD CONSTRAINT overtime_requests_manager_approved_by_foreign FOREIGN KEY (manager_approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.overtime_requests
    ADD CONSTRAINT overtime_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_bank_account_id_foreign FOREIGN KEY (bank_account_id) REFERENCES public.bank_accounts(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_fiscal_period_id_foreign FOREIGN KEY (fiscal_period_id) REFERENCES public.fiscal_periods(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES public.invoices(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.payroll_schema
    ADD CONSTRAINT payroll_schema_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.penalties
    ADD CONSTRAINT penalties_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.penalties
    ADD CONSTRAINT penalties_penalty_type_id_foreign FOREIGN KEY (penalty_type_id) REFERENCES public.penalty_types(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.penalties
    ADD CONSTRAINT penalties_salary_adjustment_request_id_foreign FOREIGN KEY (salary_adjustment_request_id) REFERENCES public.salary_adjustment_requests(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.penalties
    ADD CONSTRAINT penalties_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.penalties
    ADD CONSTRAINT penalties_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.penalty_types
    ADD CONSTRAINT penalty_types_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.permission_requests
    ADD CONSTRAINT permission_requests_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.permission_requests
    ADD CONSTRAINT permission_requests_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.permission_requests
    ADD CONSTRAINT permission_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.permissions
    ADD CONSTRAINT permissions_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.petty_cashes
    ADD CONSTRAINT petty_cashes_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id);

ALTER TABLE ONLY public.petty_cashes
    ADD CONSTRAINT petty_cashes_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id);

ALTER TABLE ONLY public.petty_cashes
    ADD CONSTRAINT petty_cashes_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.petty_cashes
    ADD CONSTRAINT petty_cashes_reimbursed_by_foreign FOREIGN KEY (reimbursed_by) REFERENCES public.users(id);

ALTER TABLE ONLY public.petty_cashes
    ADD CONSTRAINT petty_cashes_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.price_quotes
    ADD CONSTRAINT price_quotes_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.price_quotes
    ADD CONSTRAINT price_quotes_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.price_quotes
    ADD CONSTRAINT price_quotes_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.project_attachments
    ADD CONSTRAINT project_attachments_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_attachments
    ADD CONSTRAINT project_attachments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_attachments
    ADD CONSTRAINT project_attachments_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.project_boqs
    ADD CONSTRAINT project_boqs_frozen_by_foreign FOREIGN KEY (frozen_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.project_boqs
    ADD CONSTRAINT project_boqs_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_chat_messages
    ADD CONSTRAINT project_chat_messages_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_chat_messages
    ADD CONSTRAINT project_chat_messages_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.project_chat_messages
    ADD CONSTRAINT project_chat_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_chat_participant_states
    ADD CONSTRAINT project_chat_participant_states_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_chat_participant_states
    ADD CONSTRAINT project_chat_participant_states_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.project_chat_participant_states
    ADD CONSTRAINT project_chat_participant_states_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_design_stages
    ADD CONSTRAINT project_design_stages_assignee_id_foreign FOREIGN KEY (assignee_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.project_design_stages
    ADD CONSTRAINT project_design_stages_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_user
    ADD CONSTRAINT project_user_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.project_user
    ADD CONSTRAINT project_user_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.projects
    ADD CONSTRAINT projects_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES public.branches(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.projects
    ADD CONSTRAINT projects_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.projects
    ADD CONSTRAINT projects_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.projects
    ADD CONSTRAINT projects_project_manager_id_foreign FOREIGN KEY (project_manager_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.projects
    ADD CONSTRAINT projects_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.proposals
    ADD CONSTRAINT proposals_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.proposals
    ADD CONSTRAINT proposals_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.proposals
    ADD CONSTRAINT proposals_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.qr_codes
    ADD CONSTRAINT qr_codes_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.qr_codes
    ADD CONSTRAINT qr_codes_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.reconciliations
    ADD CONSTRAINT reconciliations_account_id_foreign FOREIGN KEY (account_id) REFERENCES public.chart_of_accounts(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.reconciliations
    ADD CONSTRAINT reconciliations_reconciled_by_foreign FOREIGN KEY (reconciled_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.reconciliations
    ADD CONSTRAINT reconciliations_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.request_approvals
    ADD CONSTRAINT request_approvals_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.request_approvals
    ADD CONSTRAINT request_approvals_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.resource_articles
    ADD CONSTRAINT resource_articles_primary_site_service_id_foreign FOREIGN KEY (primary_site_service_id) REFERENCES public.site_services(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.roadmap_milestones
    ADD CONSTRAINT roadmap_milestones_roadmap_id_foreign FOREIGN KEY (roadmap_id) REFERENCES public.roadmaps(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_milestones
    ADD CONSTRAINT roadmap_milestones_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_phases
    ADD CONSTRAINT roadmap_phases_roadmap_id_foreign FOREIGN KEY (roadmap_id) REFERENCES public.roadmaps(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_phases
    ADD CONSTRAINT roadmap_phases_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_task_assignees
    ADD CONSTRAINT roadmap_task_assignees_assigned_by_foreign FOREIGN KEY (assigned_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.roadmap_task_assignees
    ADD CONSTRAINT roadmap_task_assignees_roadmap_task_id_foreign FOREIGN KEY (roadmap_task_id) REFERENCES public.roadmap_tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_task_assignees
    ADD CONSTRAINT roadmap_task_assignees_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_task_assignees
    ADD CONSTRAINT roadmap_task_assignees_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_tasks
    ADD CONSTRAINT roadmap_tasks_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.roadmap_tasks
    ADD CONSTRAINT roadmap_tasks_parent_task_id_foreign FOREIGN KEY (parent_task_id) REFERENCES public.roadmap_tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_tasks
    ADD CONSTRAINT roadmap_tasks_phase_id_foreign FOREIGN KEY (phase_id) REFERENCES public.roadmap_phases(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_tasks
    ADD CONSTRAINT roadmap_tasks_roadmap_id_foreign FOREIGN KEY (roadmap_id) REFERENCES public.roadmaps(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmap_tasks
    ADD CONSTRAINT roadmap_tasks_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.roadmap_tasks
    ADD CONSTRAINT roadmap_tasks_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmaps
    ADD CONSTRAINT roadmaps_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.roadmaps
    ADD CONSTRAINT roadmaps_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roadmaps
    ADD CONSTRAINT roadmaps_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.role_permission
    ADD CONSTRAINT role_permission_permission_id_foreign FOREIGN KEY (permission_id) REFERENCES public.permissions(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.role_permission
    ADD CONSTRAINT role_permission_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.salaries
    ADD CONSTRAINT salaries_fiscal_period_id_foreign FOREIGN KEY (fiscal_period_id) REFERENCES public.fiscal_periods(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.salaries
    ADD CONSTRAINT salaries_processed_by_foreign FOREIGN KEY (processed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.salaries
    ADD CONSTRAINT salaries_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.salaries
    ADD CONSTRAINT salaries_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.salary_adjustment_requests
    ADD CONSTRAINT salary_adjustment_requests_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.salary_adjustment_requests
    ADD CONSTRAINT salary_adjustment_requests_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.salary_adjustment_requests
    ADD CONSTRAINT salary_adjustment_requests_manager_approved_by_foreign FOREIGN KEY (manager_approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.salary_adjustment_requests
    ADD CONSTRAINT salary_adjustment_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.salary_advance_postponements
    ADD CONSTRAINT salary_advance_postponements_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.salary_advance_postponements
    ADD CONSTRAINT salary_advance_postponements_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.salary_advance_postponements
    ADD CONSTRAINT salary_advance_postponements_salary_advance_request_id_foreign FOREIGN KEY (salary_advance_request_id) REFERENCES public.salary_advance_requests(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.salary_advance_requests
    ADD CONSTRAINT salary_advance_requests_admin_reviewed_by_foreign FOREIGN KEY (admin_reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.salary_advance_requests
    ADD CONSTRAINT salary_advance_requests_hr_reviewed_by_foreign FOREIGN KEY (hr_reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.salary_advance_requests
    ADD CONSTRAINT salary_advance_requests_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.salary_advance_requests
    ADD CONSTRAINT salary_advance_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.settlement_entries
    ADD CONSTRAINT settlement_entries_client_file_id_foreign FOREIGN KEY (client_file_id) REFERENCES public.client_files(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.settlement_entries
    ADD CONSTRAINT settlement_entries_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.settlement_entries
    ADD CONSTRAINT settlement_entries_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.shifts
    ADD CONSTRAINT shifts_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.short_leave_requests
    ADD CONSTRAINT short_leave_requests_admin_reviewed_by_foreign FOREIGN KEY (admin_reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.short_leave_requests
    ADD CONSTRAINT short_leave_requests_hr_reviewed_by_foreign FOREIGN KEY (hr_reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.short_leave_requests
    ADD CONSTRAINT short_leave_requests_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.short_leave_requests
    ADD CONSTRAINT short_leave_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.stock_count_lines
    ADD CONSTRAINT stock_count_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES public.inventory_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.stock_count_lines
    ADD CONSTRAINT stock_count_lines_stock_count_id_foreign FOREIGN KEY (stock_count_id) REFERENCES public.stock_counts(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.stock_counts
    ADD CONSTRAINT stock_counts_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_cost_center_id_foreign FOREIGN KEY (cost_center_id) REFERENCES public.cost_centers(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_from_warehouse_id_foreign FOREIGN KEY (from_warehouse_id) REFERENCES public.warehouses(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_item_id_foreign FOREIGN KEY (item_id) REFERENCES public.inventory_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_to_warehouse_id_foreign FOREIGN KEY (to_warehouse_id) REFERENCES public.warehouses(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_warehouse_id_foreign FOREIGN KEY (warehouse_id) REFERENCES public.warehouses(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_requested_by_foreign FOREIGN KEY (requested_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.supply_orders
    ADD CONSTRAINT supply_orders_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.tags
    ADD CONSTRAINT tags_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_activities
    ADD CONSTRAINT task_activities_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_activities
    ADD CONSTRAINT task_activities_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_activities
    ADD CONSTRAINT task_activities_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_attachments
    ADD CONSTRAINT task_attachments_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_attachments
    ADD CONSTRAINT task_attachments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_attachments
    ADD CONSTRAINT task_attachments_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_comment_attachments
    ADD CONSTRAINT task_comment_attachments_task_comment_id_foreign FOREIGN KEY (task_comment_id) REFERENCES public.task_comments(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_comment_attachments
    ADD CONSTRAINT task_comment_attachments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_comments
    ADD CONSTRAINT task_comments_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_comments
    ADD CONSTRAINT task_comments_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_comments
    ADD CONSTRAINT task_comments_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_dependencies
    ADD CONSTRAINT task_dependencies_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_dependencies
    ADD CONSTRAINT task_dependencies_depends_on_task_id_foreign FOREIGN KEY (depends_on_task_id) REFERENCES public.tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_dependencies
    ADD CONSTRAINT task_dependencies_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_dependencies
    ADD CONSTRAINT task_dependencies_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_subtask_attachments
    ADD CONSTRAINT task_subtask_attachments_task_subtask_id_foreign FOREIGN KEY (task_subtask_id) REFERENCES public.task_subtasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_subtask_attachments
    ADD CONSTRAINT task_subtask_attachments_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_subtasks
    ADD CONSTRAINT task_subtasks_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.task_subtasks
    ADD CONSTRAINT task_subtasks_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_subtasks
    ADD CONSTRAINT task_subtasks_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_subtasks
    ADD CONSTRAINT task_subtasks_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_tag
    ADD CONSTRAINT task_tag_tag_id_foreign FOREIGN KEY (tag_id) REFERENCES public.tags(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.task_tag
    ADD CONSTRAINT task_tag_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.tasks
    ADD CONSTRAINT tasks_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.tasks
    ADD CONSTRAINT tasks_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.tasks
    ADD CONSTRAINT tasks_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.tasks
    ADD CONSTRAINT tasks_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.ticket_messages
    ADD CONSTRAINT ticket_messages_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.ticket_messages
    ADD CONSTRAINT ticket_messages_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.tickets(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.ticket_messages
    ADD CONSTRAINT ticket_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_client_id_foreign FOREIGN KEY (client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_requester_id_foreign FOREIGN KEY (requester_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.tickets
    ADD CONSTRAINT tickets_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.timesheets
    ADD CONSTRAINT timesheets_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.timesheets
    ADD CONSTRAINT timesheets_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.timesheets
    ADD CONSTRAINT timesheets_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.tasks(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.timesheets
    ADD CONSTRAINT timesheets_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.timesheets
    ADD CONSTRAINT timesheets_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.training_courses
    ADD CONSTRAINT training_courses_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.training_nominations
    ADD CONSTRAINT training_nominations_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.training_nominations
    ADD CONSTRAINT training_nominations_expense_id_foreign FOREIGN KEY (expense_id) REFERENCES public.expenses(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.training_nominations
    ADD CONSTRAINT training_nominations_nominated_by_foreign FOREIGN KEY (nominated_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.training_nominations
    ADD CONSTRAINT training_nominations_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.training_nominations
    ADD CONSTRAINT training_nominations_training_course_id_foreign FOREIGN KEY (training_course_id) REFERENCES public.training_courses(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.training_nominations
    ADD CONSTRAINT training_nominations_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.trip_section_fields
    ADD CONSTRAINT trip_section_fields_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.trip_section_fields
    ADD CONSTRAINT trip_section_fields_trip_section_id_foreign FOREIGN KEY (trip_section_id) REFERENCES public.trip_sections(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.trip_sections
    ADD CONSTRAINT trip_sections_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.trip_sections
    ADD CONSTRAINT trip_sections_trip_id_foreign FOREIGN KEY (trip_id) REFERENCES public.trips(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.trips
    ADD CONSTRAINT trips_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.trips
    ADD CONSTRAINT trips_driver_id_foreign FOREIGN KEY (driver_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.trips
    ADD CONSTRAINT trips_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.trips
    ADD CONSTRAINT trips_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.trips
    ADD CONSTRAINT trips_vehicle_id_foreign FOREIGN KEY (vehicle_id) REFERENCES public.vehicles(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_invites
    ADD CONSTRAINT user_invites_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.user_permission_overrides
    ADD CONSTRAINT user_permission_overrides_permission_id_foreign FOREIGN KEY (permission_id) REFERENCES public.permissions(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_permission_overrides
    ADD CONSTRAINT user_permission_overrides_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_permission_overrides
    ADD CONSTRAINT user_permission_overrides_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_role
    ADD CONSTRAINT user_role_assigned_by_foreign FOREIGN KEY (assigned_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.user_role
    ADD CONSTRAINT user_role_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.roles(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_role
    ADD CONSTRAINT user_role_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_security_events
    ADD CONSTRAINT user_security_events_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.user_security_profiles
    ADD CONSTRAINT user_security_profiles_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_sessions
    ADD CONSTRAINT user_sessions_personal_access_token_id_foreign FOREIGN KEY (personal_access_token_id) REFERENCES public.personal_access_tokens(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_sessions
    ADD CONSTRAINT user_sessions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_work_site
    ADD CONSTRAINT user_work_site_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.user_work_site
    ADD CONSTRAINT user_work_site_work_site_id_foreign FOREIGN KEY (work_site_id) REFERENCES public.work_sites(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_branch_id_foreign FOREIGN KEY (branch_id) REFERENCES public.branches(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_manager_id_foreign FOREIGN KEY (manager_id) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_payroll_schema_id_foreign FOREIGN KEY (payroll_schema_id) REFERENCES public.payroll_schema(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_portal_client_id_foreign FOREIGN KEY (portal_client_id) REFERENCES public.clients(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.vehicles
    ADD CONSTRAINT vehicles_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES public.assets(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.vehicles
    ADD CONSTRAINT vehicles_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.voucher_attachments
    ADD CONSTRAINT voucher_attachments_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES public.users(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.voucher_attachments
    ADD CONSTRAINT voucher_attachments_voucher_id_foreign FOREIGN KEY (voucher_id) REFERENCES public.vouchers(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.warehouses
    ADD CONSTRAINT warehouses_project_id_foreign FOREIGN KEY (project_id) REFERENCES public.projects(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.warehouses
    ADD CONSTRAINT warehouses_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.work_sites
    ADD CONSTRAINT work_sites_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES public.tenants(id) ON DELETE CASCADE;
