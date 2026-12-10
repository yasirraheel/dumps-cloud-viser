<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Explanation improvement, 2026-12-10 (requested by Asif while
 * studying). Question #9 (id 12): WLC RADIUS authentication for
 * local wireless clients. The stored explanation was correct but
 * too brief; this replaces it with a fuller walk-through of the
 * exhibit and of the Network User vs Management roles.
 * Question text, options and the correct answer are untouched.
 * Guarded by the exact question id and title.
 */
return new class extends Migration {
    public function up(): void
    {
        $title = 'Refer to the exhibit. A network engineer configures the Cisco WLC to authenticate local wireless clients against a RADIUS server. Which action completes this configuration? (Choose one answer)';

        $explanation = <<<'HTML'
<div class="explanation-rich-content">
  <div class="expl-card concept-card">
    <div class="section-title-concept">📌 Core Concept: What the Question Is Really Asking</div>
    <p>The engineer is adding a RADIUS server to the Cisco Wireless LAN Controller (WLC) so that wireless clients must prove who they are before they are allowed on the WLAN. "Local wireless clients" means the normal end users in the building: laptops and phones connecting to the Wi-Fi. Their usernames and passwords are not stored on the WLC itself; the WLC forwards each login attempt to the RADIUS server, and the RADIUS server checks the credentials and answers accept or reject. This is the AAA model: the WLC is the authenticator, the RADIUS server is the authentication server, and the client is the supplicant (802.1X/EAP).</p>
    <p>On a Cisco WLC, one RADIUS server entry can be scoped for two completely different jobs, and the WLC decides the job from two checkboxes on this exact screen: <strong>Network User</strong> and <strong>Management</strong>. Until one of them is selected, the server entry exists but the WLC does not know what to use it for.</p>
  </div>

  <div class="expl-card concept-card">
    <div class="section-title-concept">🔍 Reading the Exhibit Line by Line</div>
    <ul>
      <li><strong>Server IP Address 192.168.25.2</strong> and <strong>Port Number 1812</strong>: the address of the RADIUS server and the standard UDP port for RADIUS authentication. Already filled in correctly.</li>
      <li><strong>Shared Secret</strong>: the password the WLC and the RADIUS server use to trust each other. Already entered.</li>
      <li><strong>Server Status: Enabled</strong>: the server entry is switched on. Already correct.</li>
      <li><strong>Support for CoA: Disabled</strong>: Change of Authorization is an optional extra (used with Cisco ISE to change a client's state after login). Not needed for basic authentication.</li>
      <li><strong>Network User: unchecked</strong> and <strong>Management: unchecked</strong>: this is the missing piece. The server is defined and enabled, but it is not yet assigned to any job, so no client login will ever be sent to it.</li>
    </ul>
  </div>

  <div class="expl-card correct-card">
    <h4 class="section-title-correct">✓ Why the Correct Answer is Correct:</h4>
    <ul>
      <li><span class="opt-tag correct">Correct</span> <strong>Enable the Network User option</strong>: ticking <strong>Network User</strong> tells the WLC "use this RADIUS server to authenticate wireless network users", meaning the end-user clients joining the WLAN (802.1X/EAP logins, and MAC filtering where configured). The question asks about local wireless clients, which is exactly this job, so this single checkbox completes the configuration. After it is enabled and the WLAN is set to use RADIUS authentication, each client login is sent to 192.168.25.2 on UDP 1812 and the RADIUS server's accept or reject decides whether the client gets on the network.</li>
    </ul>
  </div>

  <div class="expl-card incorrect-card">
    <h4 class="section-title-incorrect">✗ Why Other Options are Incorrect:</h4>
    <ul>
      <li><span class="opt-tag wrong">Wrong</span> <strong>Enable Support for CoA</strong>: CoA (Change of Authorization, RFC 5176) lets a policy server like Cisco ISE change a client's authorization after it has already logged in, for example moving it to a quarantine VLAN. It is an optional add-on and does nothing to make basic client authentication work. The configuration would still be incomplete because the server still has no assigned job.</li>
      <li><span class="opt-tag wrong">Wrong</span> <strong>Disable the Server Status</strong>: Server Status is already Enabled, which is correct. Disabling it would switch the RADIUS server entry off completely, so the WLC would not send it any authentication requests at all. That breaks the configuration instead of completing it.</li>
      <li><span class="opt-tag wrong">Wrong</span> <strong>Enable the Management option</strong>: the <strong>Management</strong> checkbox scopes this RADIUS server for administrative logins to the WLC itself, meaning IT staff signing in to the WLC GUI or CLI. It has nothing to do with wireless clients joining the WLAN. Selecting Management would authenticate the engineers, not the users, so the clients in the question would still not be authenticated against RADIUS.</li>
    </ul>
  </div>

  <div class="expl-card tip-card">
    <h4 class="section-title-tip">💡 CCNA Exam Tip:</h4>
    <p>On the WLC RADIUS screen, always check the two scope checkboxes first. <strong>Network User = wireless clients joining the WLAN.</strong> <strong>Management = admins logging in to the WLC.</strong> If the question mentions clients, users or WLAN authentication, the answer is Network User. If it mentions administrators managing the controller, the answer is Management. A server that is defined and Enabled but has neither box ticked is configured on paper only; it will never receive a single authentication request.</p>
  </div>
</div>
HTML;

        $current = DB::table('questions')->where('id', 12)->value('title');
        if ($current === $title) {
            DB::table('questions')->where('id', 12)->update(['explanation' => $explanation]);
        }
    }

    public function down(): void
    {
        // Intentionally a no-op: the improved explanation stays.
    }
};
