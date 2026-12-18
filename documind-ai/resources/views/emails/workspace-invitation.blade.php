<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DocuMind AI Invitation</title>
</head>

<body style="margin:0; padding:0; background:#f4f5f9; font-family:Arial,sans-serif; color:#18181b;">

<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" style="padding:40px 16px;">

    <table width="100%" cellpadding="0" cellspacing="0"
           role="presentation"
           style="max-width:560px;">

        <!-- Brand -->
        <tr>
            <td align="center" style="padding-bottom:24px;">
                <img src="{{ $logoUrl }}" width="44" height="44" alt="DocuMind AI"
                     style="display:inline-block; vertical-align:middle; border:0; outline:none; width:44px; height:44px;">

                <span style="font-size:22px; font-weight:bold; margin-left:10px; vertical-align:middle;">
                    DocuMind AI
                </span>
            </td>
        </tr>

        <!-- Main card -->
        <tr>
            <td style="background:#ffffff; border:1px solid #e4e4e7; border-radius:16px; padding:32px 24px;">

                <p style="text-align:center; color:#6366f1; font-size:12px; font-weight:bold; letter-spacing:2px;">
                    WORKSPACE INVITATION
                </p>

                <h1 style="text-align:center; font-size:30px; margin:20px 0 16px;">
                    You're invited!
                </h1>

                <p style="text-align:center; font-size:15px; line-height:1.7; color:#71717a;">
                    <strong style="color:#18181b;">
                        {{ $inviterName }}
                    </strong>
                    has invited you to collaborate in a workspace on DocuMind AI.
                </p>

                <!-- Workspace information -->
                <table width="100%" cellpadding="0" cellspacing="0"
                       role="presentation"
                       style="background:#f9fafb; border:1px solid #e4e4e7; border-radius:10px; margin-top:28px;">

                    <tr>
                        <td style="padding:20px;">
                            <p style="margin:0; color:#71717a; font-size:11px; letter-spacing:1px;">
                                WORKSPACE
                            </p>

                            <p style="margin:8px 0 20px; font-size:20px; font-weight:bold;">
                                {{ $workspaceName }}
                            </p>

                            <table width="100%" role="presentation"
                                   style="border-top:1px solid #e4e4e7;">
                                <tr>
                                    <td style="padding-top:15px; color:#71717a; font-size:14px;">
                                        Invited as
                                    </td>

                                    <td align="right" style="padding-top:15px; color:#6366f1; font-weight:bold; font-size:14px;">
                                        {{ ucfirst($role) }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                </table>

                <!-- Accept button -->
                <table width="100%" cellpadding="0" cellspacing="0"
                       role="presentation"
                       style="margin-top:28px;">
                    <tr>
                        <td align="center"
                            bgcolor="#6366f1"
                            style="border-radius:8px;">

                            <a href="{{ $invitationUrl }}"
                               style="display:block; padding:16px; color:#ffffff; font-size:15px; font-weight:bold; text-decoration:none;">
                                Accept invitation &rarr;
                            </a>

                        </td>
                    </tr>
                </table>

                <p style="text-align:center; color:#71717a; font-size:13px; line-height:1.7; margin:24px 0 16px;">
                    Sign in or register using the email address that received this invitation.
                </p>

                <!-- Manual invitation code -->
                <div style="background:#f4f4f5; border:1px solid #e4e4e7; padding:18px; border-radius:8px; text-align:center;">

                    <p style="color:#71717a; font-size:12px; margin:0 0 10px;">
                        YOUR INVITATION CODE
                    </p>

                    <p style="font-family:monospace; font-size:13px; font-weight:bold; color:#6366f1; word-break:break-all; margin:0;">
                        {{ $token }}
                    </p>

                </div>

                <p style="font-size:12px; text-align:center; color:#71717a; line-height:1.7;">
                    Alternatively, paste this code in
                    <strong>Workspace Tools &rarr; Join workspace</strong>.
                </p>

                <!-- Expiration -->
                <p style="background:#f9fafb; border-radius:6px; padding:12px; text-align:center; color:#71717a; font-size:12px; margin-top:24px;">
                    This invitation expires after 72 hours.
                </p>

            </td>
        </tr>

        <!-- Footer -->
        <tr>
            <td align="center" style="padding:24px 16px;">

                <p style="color:#71717a; font-size:12px; line-height:1.7;">
                    If you were not expecting this invitation,
                    you can safely ignore this email.
                </p>

                <p style="color:#a1a1aa; font-size:12px; margin-top:24px;">
                    &copy; {{ date('Y') }} DocuMind AI.
                    All rights reserved.
                </p>

                <p style="color:#a1a1aa; font-size:11px;">
                    Intelligent document management, simplified.
                </p>

            </td>
        </tr>

    </table>

</td>
</tr>
</table>

</body>
</html>
