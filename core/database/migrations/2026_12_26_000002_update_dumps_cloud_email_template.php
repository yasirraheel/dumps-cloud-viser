<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $template = <<<'HTML'
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{site_name}}</title>
<style type="text/css">
  .ReadMsgBody { width: 100%; background-color: #0b0d0e; }
  .ExternalClass { width: 100%; background-color: #0b0d0e; }
  .ExternalClass, .ExternalClass p, .ExternalClass span, .ExternalClass font, .ExternalClass td, .ExternalClass div { line-height: 140%; }
  body { -webkit-text-size-adjust: none; -ms-text-size-adjust: none; margin: 0; padding: 0; background-color: #0b0d0e; }
  table { border-spacing: 0; border-collapse: collapse; margin: 0 auto; }
  a { color: {{base_color}}; text-decoration: none; }
  @media only screen and (max-width: 620px) {
    .email-card { width: 94% !important; }
    .email-pad { padding-left: 22px !important; padding-right: 22px !important; }
  }
</style>
<table width="100%" bgcolor="#0b0d0e" border="0" cellpadding="0" cellspacing="0" style="background-color:#0b0d0e; padding: 36px 0;">
  <tr>
    <td align="center">
      <table class="email-card" width="600" border="0" cellpadding="0" cellspacing="0" style="width:600px; max-width:600px; border-radius:12px; overflow:hidden; border:1px solid #1f2428; background-color:#ffffff;">
        <!-- Dynamic Top Accent Bar -->
        <tr>
          <td height="4" bgcolor="{{base_color}}" style="background-color:{{base_color}}; font-size:0; line-height:0;">&nbsp;</td>
        </tr>
        <!-- VIP Dark Header with Dumps.Cloud Logo -->
        <tr>
          <td class="email-pad" bgcolor="#0f1214" align="center" style="background-color:#0f1214; padding: 28px 36px 24px; border-bottom: 1px solid #1f2428;">
            <a href="{{site_url}}" target="_blank" style="display:inline-block;">
              <img src="{{logo_url}}" width="210" alt="{{site_name}}" style="display:block; border:0; max-width:210px; height:auto;">
            </a>
            <div style="margin-top:10px; font-family:'Segoe UI', Arial, sans-serif; font-size:11px; font-weight:700; letter-spacing:1.6px; text-transform:uppercase; color:{{base_color}};">
              System Notification
            </div>
          </td>
        </tr>
        <!-- Body Content -->
        <tr>
          <td class="email-pad" bgcolor="#ffffff" style="background-color:#ffffff; padding: 34px 36px 30px; text-align:left;">
            <h2 style="margin:0 0 6px; font-family:'Segoe UI', Arial, sans-serif; font-size:20px; font-weight:700; color:#111827;">
              Hello {{fullname}}
            </h2>
            <p style="margin:0 0 18px; font-family:'Segoe UI', Arial, sans-serif; font-size:13px; color:#6b7280;">
              Account: <strong style="color:#374151;">{{username}}</strong>
            </p>
            <table width="48" border="0" cellpadding="0" cellspacing="0" style="margin:0 0 22px;">
              <tr>
                <td height="3" bgcolor="{{base_color}}" style="background-color:{{base_color}}; border-radius:2px; font-size:0; line-height:0;">&nbsp;</td>
              </tr>
            </table>
            <div style="font-family:'Segoe UI', Arial, sans-serif; font-size:15px; line-height:1.7; color:#374151;">
              {{message}}
            </div>
          </td>
        </tr>
        <!-- Footer -->
        <tr>
          <td class="email-pad" bgcolor="#f8fafc" align="center" style="background-color:#f8fafc; padding: 18px 36px; border-top:1px solid #e5e7eb;">
            <p style="margin:0; font-family:'Segoe UI', Arial, sans-serif; font-size:12px; color:#6b7280;">
              &copy; {{current_year}} <a href="{{site_url}}" style="color:{{base_color}}; font-weight:700; text-decoration:none;">{{site_name}}</a>. All Rights Reserved.
            </p>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
HTML;

        DB::table('general_settings')->update([
            'email_template' => $template,
        ]);
    }

    public function down(): void
    {
        // No-op
    }
};
