<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New feedback | DocuMind AI</title>
</head>

<body style="margin:0; padding:0; background:#f4f5f9; font-family:Arial,sans-serif; color:#18181b;">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" style="padding:40px 16px;">
    <table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="max-width:560px;">
        <tr>
            <td align="center" style="padding-bottom:24px;">
                <img src="{{ $logoUrl }}" width="44" height="44" alt="DocuMind AI"
                     style="display:inline-block; vertical-align:middle; border:0; width:44px; height:44px;">
                <span style="font-size:22px; font-weight:bold; margin-left:10px; vertical-align:middle;">DocuMind AI</span>
            </td>
        </tr>
        <tr>
            <td style="background:#ffffff; border:1px solid #e4e4e7; border-radius:16px; padding:32px 24px;">
                <p style="margin:0; color:#6366f1; font-size:12px; font-weight:bold; letter-spacing:2px;">NEW FEEDBACK</p>
                <h1 style="font-size:24px; margin:14px 0 20px;">
                    {{ str_repeat('★', $rating) }}{{ str_repeat('☆', 5 - $rating) }}
                    <span style="font-size:14px; color:#71717a; font-weight:normal;">&nbsp;{{ $rating }}/5</span>
                </h1>
                <table width="100%" role="presentation" style="font-size:14px; border-top:1px solid #e4e4e7;">
                    <tr>
                        <td style="padding:12px 0; color:#71717a;">Category</td>
                        <td align="right" style="padding:12px 0; font-weight:bold;">{{ $categoryLabel }}</td>
                    </tr>
                    <tr>
                        <td style="padding:0 0 12px; color:#71717a;">Submitted by</td>
                        <td align="right" style="padding:0 0 12px;">{{ $registered ? 'Signed-in user' : 'Visitor' }}{{ $hasContact ? ' (contact details provided)' : '' }}</td>
                    </tr>
                </table>
                <div style="background:#f9fafb; border:1px solid #e4e4e7; border-radius:10px; padding:16px; font-size:14px; line-height:1.7; white-space:pre-wrap;">{{ $body }}</div>
                <table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin-top:24px;">
                    <tr>
                        <td align="center" bgcolor="#6366f1" style="border-radius:8px;">
                            <a href="{{ $inboxUrl }}" style="display:block; padding:14px; color:#ffffff; font-size:14px; font-weight:bold; text-decoration:none;">Open feedback inbox &rarr;</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td align="center" style="padding:24px 16px; color:#a1a1aa; font-size:12px;">
                &copy; {{ date('Y') }} DocuMind AI. Contact details are available in the inbox only.
            </td>
        </tr>
    </table>
</td>
</tr>
</table>
</body>
</html>
