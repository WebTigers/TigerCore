<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Integration\Mailform;

use Mailform_Model_Message;
use Mailform_Service_Mailform;
use Mailform_Service_Render;
use Newsletter_Model_Subscriber;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tiger\Tests\Support\IntegrationTestCase;
use Tiger_Mail;
use Tiger_Model_Config;
use Tiger_Model_Org;
use Zend_Mail_Transport_Abstract;

/**
 * The public contact form against a real database (TIGER-583). Pins what makes a guest-postable
 * mail endpoint safe and honest: the recipient is a server setting no posted field can change, header
 * injection is impossible, a message is stored before it is mailed, a failed send is reported (never a
 * silent success), the anti-bot gates, the newsletter hand-off, and the admin inbox's org fence.
 */
#[CoversClass(Mailform_Service_Mailform::class)]
#[CoversClass(Mailform_Service_Render::class)]
#[CoversClass(Mailform_Model_Message::class)]
final class MailformServiceTest extends IntegrationTestCase
{
    private const SITE_ORG  = 'org-test';
    private const RECIPIENT = 'owner@example.com';

    private ?MailCapture $mail = null;
    private $transportBefore = null;
    private $siteOrgBefore = null;
    private $configBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        \Zend_Registry::set('tiger.auth.stateless', true);
        $_SERVER['REMOTE_ADDR']     = '198.51.100.' . random_int(1, 250);
        $_SERVER['HTTP_USER_AGENT'] = 'phpunit';

        $prop = new \ReflectionProperty(Tiger_Model_Org::class, '_siteOrgId');
        $this->siteOrgBefore = $prop->getValue();
        Tiger_Model_Org::setSiteOrgId(self::SITE_ORG);

        $this->transportBefore = (new \ReflectionProperty(Tiger_Mail::class, '_defaultTransport'))->getValue();
        $this->mail = new MailCapture();
        Tiger_Mail::setDefaultTransport($this->mail);
    }

    protected function tearDown(): void
    {
        Tiger_Mail::setDefaultTransport($this->transportBefore);
        $reg = \Zend_Registry::getInstance();
        if ($reg->offsetExists('tiger.auth.stateless')) { $reg->offsetUnset('tiger.auth.stateless'); }
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']);
        (new \ReflectionProperty(Tiger_Model_Org::class, '_siteOrgId'))->setValue(null, $this->siteOrgBefore);
        Tiger_Model_Config::resetCache();
        if ($this->configBefore !== null) { \Zend_Registry::set('Zend_Config', $this->configBefore); \Tiger_Log::reset(); }
        parent::tearDown();
    }

    // ---- helpers ---------------------------------------------------------------------------------

    private function setRecipient(string $address, string $orgId = self::SITE_ORG): void
    {
        (new Tiger_Model_Config())->set(Tiger_Model_Config::SCOPE_ORG, $orgId, Mailform_Service_Mailform::CONFIG_RECIPIENT, $address);
        Tiger_Model_Config::resetCache();
    }

    /** The failure path logs a Tiger_Log line; point it at the null sink so the strict suite stays quiet. */
    private function silenceLog(): void
    {
        $this->configBefore = \Zend_Registry::isRegistered('Zend_Config') ? \Zend_Registry::get('Zend_Config') : null;
        $arr = $this->configBefore ? $this->configBefore->toArray() : [];
        $arr['tiger']['log']['writer'] = 'null';
        \Zend_Registry::set('Zend_Config', new \Zend_Config($arr, true));
        \Tiger_Log::reset();
    }

    /** @return object the response envelope */
    private function call(string $method, array $params = []): object
    {
        $svc = new Mailform_Service_Mailform();
        $svc->$method($params);
        return $svc->getResponse();
    }

    private function send(array $params = []): object
    {
        return $this->call('send', $params + [
            'name'    => 'Casting Director',
            'email'   => 'casting@studio.example',
            'message' => "Hello,\nwe'd like to audition you.",
            '_t'      => time() - 30,
        ]);
    }

    /** @return array<int,array> */
    private function rows(string $orgId = self::SITE_ORG): array
    {
        return (new Mailform_Model_Message())->forOrg($orgId);
    }

    // ---- the public send -------------------------------------------------------------------------

    #[Test]
    public function with_no_recipient_set_the_form_refuses_and_stores_nothing(): void
    {
        $res = $this->send();

        $this->assertSame(0, (int) $res->result);
        $this->assertSame([], $this->rows());
        $this->assertSame([], $this->mail->sent);
    }

    #[Test]
    public function a_message_is_stored_and_emailed_to_the_owner_with_the_visitor_as_reply_to(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $res = $this->send(['subject' => 'Audition']);

        $this->assertSame(1, (int) $res->result);
        $this->assertCount(1, $this->mail->sent);
        $sent = $this->mail->sent[0];
        $this->assertSame([self::RECIPIENT], $sent['to'], 'only the configured owner receives it');
        $this->assertStringContainsString('Reply-To: Casting Director <casting@studio.example>', $sent['header']);
        $this->assertStringContainsString("we'd like to audition you", $sent['body']);

        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('casting@studio.example', $rows[0]['email']);
        $this->assertSame('Audition', $rows[0]['subject']);
        $this->assertSame(Mailform_Model_Message::MAIL_SENT, $rows[0]['mail_status']);
        $this->assertSame(Mailform_Model_Message::STATUS_NEW, $rows[0]['status']);
    }

    #[Test]
    public function no_posted_field_can_change_who_receives_the_message(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $this->send([
            'recipient' => 'victim@example.org',
            'to'        => 'victim@example.org',
            'cc'        => 'victim@example.org',
            'bcc'       => 'victim@example.org',
            'email'     => 'casting@studio.example',
        ]);

        $this->assertCount(1, $this->mail->sent);
        $this->assertSame([self::RECIPIENT], $this->mail->sent[0]['to']);
        $this->assertStringNotContainsString('victim@example.org', $this->mail->sent[0]['header']);
    }

    #[Test]
    public function line_breaks_in_name_or_subject_cannot_inject_a_header(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $this->send([
            'name'    => "Mallory\r\nBcc: victim@example.org",
            'subject' => "Hi\nBcc: victim@example.org",
        ]);

        $this->assertCount(1, $this->mail->sent);
        $this->assertDoesNotMatchRegularExpression('/^Bcc:/mi', $this->mail->sent[0]['header']);
        $this->assertSame([self::RECIPIENT], $this->mail->sent[0]['to']);
        // Zend_Mail also guards its headers; ours collapses the values first, so what's stored is one line too.
        $row = $this->rows()[0];
        $this->assertSame('Mallory Bcc: victim@example.org', $row['name']);
        $this->assertSame('Hi Bcc: victim@example.org', $row['subject']);
    }

    #[Test]
    public function a_failed_send_is_reported_and_the_stored_message_is_flagged(): void
    {
        $this->setRecipient(self::RECIPIENT);
        $this->mail->fail = true;
        $this->silenceLog();

        $res = $this->send();

        $this->assertSame(0, (int) $res->result, 'never a silent success');
        $rows = $this->rows();
        $this->assertCount(1, $rows, 'the message is kept even though the mail failed');
        $this->assertSame(Mailform_Model_Message::MAIL_FAILED, $rows[0]['mail_status']);
    }

    #[Test]
    public function a_honeypot_hit_looks_like_success_but_stores_and_sends_nothing(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $res = $this->send(['_hp' => 'http://spam.example']);

        $this->assertSame(1, (int) $res->result);
        $this->assertSame([], $this->rows());
        $this->assertSame([], $this->mail->sent);
    }

    #[Test]
    public function a_form_submitted_too_fast_is_refused(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $res = $this->send(['_t' => time()]);

        $this->assertSame(0, (int) $res->result);
        $this->assertSame([], $this->rows());
    }

    #[Test]
    public function an_invalid_email_is_a_field_error(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $res = $this->send(['email' => 'not-an-address']);

        $this->assertSame(0, (int) $res->result);
        $this->assertArrayHasKey('email', (array) $res->form);
        $this->assertSame([], $this->rows());
    }

    #[Test]
    public function a_new_tld_address_is_accepted(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $res = $this->send(['email' => 'agent@talent.agency']);

        $this->assertSame(1, (int) $res->result, 'ZF1\'s stale TLD list must not refuse a real sender');
    }

    #[Test]
    public function one_address_is_rate_limited(): void
    {
        $this->setRecipient(self::RECIPIENT);

        for ($i = 0; $i < Mailform_Service_Mailform::RATE_LIMIT; $i++) {
            $this->assertSame(1, (int) $this->send()->result);
        }
        $res = $this->send();

        $this->assertSame(0, (int) $res->result);
        $this->assertCount(Mailform_Service_Mailform::RATE_LIMIT, $this->rows());
    }

    #[Test]
    public function also_subscribe_creates_a_pending_newsletter_opt_in_only(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $this->send(['subscribe' => '1', 'email' => 'fan@example.com']);

        $sub = (new Newsletter_Model_Subscriber())->forEmail(self::SITE_ORG, 'fan@example.com');
        $this->assertNotNull($sub);
        $this->assertSame(Newsletter_Model_Subscriber::STATUS_PENDING, $sub['status'], 'consent waits for the confirmation link');
        $this->assertSame('mailform', $sub['consent_source']);
        $this->assertSame(1, (int) $this->rows()[0]['subscribed']);
        $this->assertCount(2, $this->mail->sent, 'the owner\'s copy + the newsletter confirmation');
    }

    #[Test]
    public function without_the_box_ticked_nobody_is_subscribed(): void
    {
        $this->setRecipient(self::RECIPIENT);

        $this->send(['email' => 'quiet@example.com']);

        $this->assertNull((new Newsletter_Model_Subscriber())->forEmail(self::SITE_ORG, 'quiet@example.com'));
    }

    // ---- the shortcode ---------------------------------------------------------------------------

    #[Test]
    public function the_shortcode_draws_nothing_until_a_recipient_is_set(): void
    {
        $this->assertSame('', (new Mailform_Service_Render())->form());

        $this->setRecipient(self::RECIPIENT);
        $html = (new Mailform_Service_Render())->form(['form' => 'casting']);

        $this->assertStringContainsString('name="method" value="send"', $html);
        $this->assertStringContainsString('name="form" value="casting"', $html);
        $this->assertStringContainsString('name="_hp"', $html);
        $this->assertStringNotContainsString(self::RECIPIENT, $html, 'the owner\'s address never reaches the page');
    }

    // ---- the admin inbox -------------------------------------------------------------------------

    #[Test]
    public function a_guest_cannot_read_the_inbox_or_change_settings(): void
    {
        $this->setRecipient(self::RECIPIENT);
        $this->send();
        $this->loginAs('guest');

        $this->assertSame(0, (int) $this->call('datatable', ['draw' => 1])->result);
        $this->assertSame(0, (int) $this->call('getSettings')->result);
        $this->assertSame(0, (int) $this->call('saveSettings', ['recipient' => 'evil@example.org'])->result);
        $this->assertSame(self::RECIPIENT, Mailform_Service_Mailform::recipient());
    }

    #[Test]
    public function an_admin_sees_the_inbox_and_triages_it(): void
    {
        $this->setRecipient(self::RECIPIENT);
        $this->send();
        $this->loginAs('admin');

        $grid = $this->call('datatable', ['draw' => 1, 'start' => 0, 'length' => 10]);
        $this->assertSame(1, (int) $grid->result);
        $data = (array) $grid->data;
        $this->assertCount(1, $data['data']);
        $id = $data['data'][0]['mailform_message_id'];

        $this->assertSame(1, (int) $this->call('setStatus', ['mailform_message_id' => $id, 'status' => 'handled'])->result);
        $this->assertSame('handled', $this->rows()[0]['status']);

        $this->assertSame(1, (int) $this->call('delete', ['mailform_message_id' => $id])->result);
        $this->assertSame([], $this->rows());
    }

    #[Test]
    public function an_admin_cannot_touch_another_orgs_message(): void
    {
        Tiger_Model_Org::setSiteOrgId('org-other');
        $this->setRecipient(self::RECIPIENT, 'org-other');
        $this->send();
        $id = $this->rows('org-other')[0]['mailform_message_id'];

        $this->loginAs('admin');   // signed in to org-test
        $this->assertSame(0, (int) $this->call('setStatus', ['mailform_message_id' => $id, 'status' => 'handled'])->result);
        $this->assertSame(0, (int) $this->call('delete', ['mailform_message_id' => $id])->result);
        $this->assertCount(1, $this->rows('org-other'), 'untouched');
    }

    #[Test]
    public function an_admin_sets_the_recipient_for_their_own_site(): void
    {
        $this->loginAs('admin');

        $res = $this->call('saveSettings', ['recipient' => 'Inbox@Example.com']);
        $this->assertSame(1, (int) $res->result);
        Tiger_Model_Config::resetCache();

        $this->assertSame('inbox@example.com', Mailform_Service_Mailform::recipient());
        $this->assertSame('inbox@example.com', ((array) $this->call('getSettings')->data)['recipient']);

        $this->assertSame(0, (int) $this->call('saveSettings', ['recipient' => 'not-an-address'])->result);
    }
}

/** Captures what Tiger_Mail would send; `fail` makes the transport throw. */
final class MailCapture extends Zend_Mail_Transport_Abstract
{
    /** @var array<int,array{to:array,header:string,body:string}> */
    public array $sent = [];
    public bool $fail = false;

    protected function _sendMail()
    {
        if ($this->fail) { throw new \Zend_Mail_Transport_Exception('transport down'); }
        $this->sent[] = [
            'to'     => $this->_mail->getRecipients(),
            'header' => (string) $this->header,
            'body'   => quoted_printable_decode((string) $this->body),
        ];
    }
}
