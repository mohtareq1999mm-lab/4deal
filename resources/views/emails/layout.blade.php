@php
    $isRtl = ($locale ?? 'ar') === 'ar';
    $dir = $isRtl ? 'rtl' : 'ltr';
    $align = $isRtl ? 'right' : 'left';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale ?? 'ar' }}" dir="{{ $dir }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>4DEAL</title>
</head>
<body data-layout="4deal" style="margin: 0; padding: 0; background-color: #f4f6f9; font-family: 'Segoe UI', Tahoma, Arial, sans-serif; color: #1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f4f6f9; padding: 32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 560px; background-color: #ffffff; border: 1px solid #e3e3e5; border-radius: 12px; overflow: hidden;">
                    <tr>
                        <td style="background-color: #142d4e; padding: 24px 32px; text-align: {{ $align }}; border-bottom: 4px solid #ff8a27;">
                            <span style="font-size: 24px; font-weight: 800; letter-spacing: 1px; color: #ffffff;">4<span style="color: #ff8a27;">DEAL</span></span>
                        </td>
                    </tr>
                    <tr>
                        <td dir="{{ $dir }}" style="padding: 32px; text-align: {{ $align }}; font-size: 15px; line-height: 1.8; color: #1f2937;">
                            @yield('content')
                            @isset($actionUrl)
                                <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin: 28px auto 0 auto;">
                                    <tr>
                                        <td align="center" bgcolor="#ff8a27" style="background-color: #ff8a27; border-radius: 8px;">
                                            <a href="{{ $actionUrl }}" style="display: inline-block; padding: 12px 32px; font-size: 15px; font-weight: 700; color: #ffffff; text-decoration: none;">{{ $actionLabel ?? $actionUrl }}</a>
                                        </td>
                                    </tr>
                                </table>
                            @endisset
                        </td>
                    </tr>
                    <tr>
                        <td dir="{{ $dir }}" style="background-color: #f8fafc; padding: 16px 32px; text-align: center; font-size: 12px; color: #6b7280; border-top: 1px solid #e3e3e5;">
                            &copy; {{ date('Y') }} 4DEAL. {{ $isRtl ? 'جميع الحقوق محفوظة.' : 'All rights reserved.' }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
