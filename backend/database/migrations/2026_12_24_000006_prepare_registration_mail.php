<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE lab_registration.mail_attempts (
 application_id lab_registration.ref REFERENCES lab_registration.approval_cases(application_id),
 event_key text NOT NULL,
 claimed_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 outcome text NOT NULL DEFAULT 'claimed' CHECK(outcome IN ('claimed','accepted','held')),
 PRIMARY KEY(application_id,event_key)
);
REVOKE ALL ON lab_registration.mail_attempts FROM PUBLIC;
CREATE FUNCTION lab_registration.claim_notice(target text)
RETURNS TABLE(event_key text,recipient text,envelope text,challenge text,digest text)
LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
DECLARE
 c lab_registration.initial_email_challenges%ROWTYPE;
 kind text;
 deadline timestamptz;
 rev bigint;
BEGIN
 IF current_database()='li_browser_pilot_test' THEN RETURN; END IF;
 PERFORM 1 FROM lab_registration.approval_cases WHERE application_id=target FOR UPDATE;
 IF NOT FOUND THEN RETURN; END IF;
 SELECT * INTO c FROM lab_registration.initial_email_challenges WHERE application_id=target FOR UPDATE;
 IF NOT FOUND THEN RETURN; END IF;
 SELECT r.encrypted_recipient INTO recipient FROM lab_registration.initial_email_recipients r
 WHERE r.application_id=target;
 IF recipient IS NULL THEN RETURN; END IF;
 IF c.confirmed_at IS NULL THEN
  IF c.delivery_started_at IS NOT NULL OR c.sealed_delivery IS NULL OR c.expires_at<=clock_timestamp()+interval '1 minute' THEN RETURN; END IF;
  kind:='confirm:'||c.challenge_id;
  envelope:=c.sealed_delivery;
  digest:=c.digest;
  challenge:=c.challenge_id;
 ELSIF EXISTS (SELECT 1 FROM lab_registration.application_rejections WHERE application_id=target) THEN
  IF EXISTS (SELECT 1 FROM lab_registration.corrections k JOIN lab_registration.web_intakes w ON w.request_id=k.original
             WHERE w.application_id=target AND k.replacement IS NOT NULL) THEN RETURN; END IF;
  kind:='rejected';
 ELSE
  SELECT a.approval_revision,coalesce(x.ends_at,lab_registration.term_end(r.started_at,r.term))
    INTO rev,deadline FROM lab_registration.current_reviewed_approvals a
    LEFT JOIN lab_registration.manager_activation_receipts r ON r.application_id=a.application_id AND r.approval_revision=a.approval_revision
    LEFT JOIN LATERAL (SELECT l.ends_at FROM lab_registration.laboratory_renewals l
     WHERE l.application_id=r.application_id ORDER BY l.revision DESC LIMIT 1) x ON true
    WHERE a.application_id=target;
  IF NOT FOUND THEN RETURN; END IF;
  IF deadline IS NULL THEN kind:='approved:'||rev;
  ELSIF deadline>clock_timestamp() AND deadline<=clock_timestamp()+interval '7 days' THEN
   kind:='expiring:'||extract(epoch FROM deadline)::bigint;
  ELSE RETURN; END IF;
 END IF;
 INSERT INTO lab_registration.mail_attempts(application_id,event_key) VALUES(c.application_id,kind) ON CONFLICT DO NOTHING;
 IF NOT FOUND THEN RETURN; END IF;
 IF challenge IS NOT NULL THEN
  UPDATE lab_registration.initial_email_challenges SET delivery_started_at=clock_timestamp() WHERE application_id=target;
 END IF;
 event_key:=kind;
 RETURN NEXT;
END $$;
CREATE FUNCTION lab_registration.finish_notice(target text,kind text,accepted boolean)
RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog AS $$
BEGIN
 UPDATE lab_registration.mail_attempts SET outcome=CASE WHEN accepted THEN 'accepted' ELSE 'held' END
 WHERE application_id=target AND event_key=kind AND outcome='claimed';
 IF NOT FOUND THEN RETURN false; END IF;
 IF accepted AND kind LIKE 'confirm:%' THEN
  UPDATE lab_registration.initial_email_challenges SET sealed_delivery=NULL,delivery_recorded_at=clock_timestamp()
   WHERE application_id=target AND 'confirm:'||challenge_id=kind AND confirmed_at IS NULL
   AND delivery_started_at IS NOT NULL AND delivery_recorded_at IS NULL;
 END IF;
 RETURN true;
END $$;
REVOKE ALL ON FUNCTION lab_registration.claim_notice(text),lab_registration.finish_notice(text,text,boolean) FROM PUBLIC;
SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve delivery history.');
    }
};
