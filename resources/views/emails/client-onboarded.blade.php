<x-email.layout :title="'New Client Onboarded – ' . ($details['client_name'] ?? $organization->name)">
    <div style="margin-bottom: 24px;">
        <p style="margin: 0 0 16px; font-size: 15px; line-height: 1.6; color: #374151;">
            A new client has been successfully registered and onboarded into <strong>Lead Panther CRM</strong>. The complete account, team, and executive configuration details are summarized below.
        </p>

        <!-- Organization / Client Summary Card -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #F9FAFB; border: 1px solid #E5E7EB; border-radius: 12px; margin-bottom: 20px; overflow: hidden;">
            <tr>
                <td style="padding: 16px 20px; background: #111827; color: #FFFFFF;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                        <tr>
                            <td>
                                <span style="font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: #9CA3AF;">CLIENT &amp; ORGANIZATION</span>
                                <h2 style="margin: 4px 0 0; font-size: 20px; font-weight: 700; color: #FFFFFF;">{{ $details['client_name'] ?? $organization->name }}</h2>
                            </td>
                            <td align="right" style="vertical-align: middle;">
                                <span style="display: inline-block; padding: 4px 10px; font-size: 11px; font-weight: 700; text-transform: uppercase; border-radius: 9999px; background: {{ ($details['status'] ?? 'active') === 'active' ? '#DCFCE7; color: #15803D;' : '#FEE2E2; color: #B91C1C;' }}">
                                    {{ ucfirst($details['status'] ?? 'Active') }}
                                </span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr>
                <td style="padding: 16px 20px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.6;">
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280; width: 40%;"><strong>Organization / Client ID:</strong></td>
                            <td style="padding: 6px 0; color: #111827; font-weight: 600;">#{{ $details['client_id'] ?? $organization->id }}</td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280;"><strong>Onboarding Date &amp; Time:</strong></td>
                            <td style="padding: 6px 0; color: #111827;">{{ $details['onboarding_time'] ?? now()->format('M d, Y h:i A T') }}</td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280;"><strong>Registered By:</strong></td>
                            <td style="padding: 6px 0; color: #111827;">{{ $details['created_by'] ?? 'Super Admin' }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- Main Account Details -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 12px; margin-bottom: 20px; overflow: hidden;">
            <tr>
                <td style="padding: 12px 20px; background: #F3F4F6; border-bottom: 1px solid #E5E7EB; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #374151;">
                    Main Login Account (Builder / Developer)
                </td>
            </tr>
            <tr>
                <td style="padding: 16px 20px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.6;">
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280; width: 40%;"><strong>Account Name:</strong></td>
                            <td style="padding: 6px 0; color: #111827; font-weight: 600;">{{ $details['main_account_name'] ?? '—' }}</td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280;"><strong>Account Email:</strong></td>
                            <td style="padding: 6px 0; color: #111827;">{{ !empty($details['main_account_email']) ? $details['main_account_email'] : 'Not provided' }}</td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280;"><strong>Mobile Number:</strong></td>
                            <td style="padding: 6px 0; color: #111827;">{{ !empty($details['main_account_phone']) ? $details['main_account_phone'] : 'Not provided' }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        @if(!empty($details['team_name']) || !empty($details['team_leader_name']))
        <!-- Team & Team Leader Details -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 12px; margin-bottom: 20px; overflow: hidden;">
            <tr>
                <td style="padding: 12px 20px; background: #F3F4F6; border-bottom: 1px solid #E5E7EB; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #374151;">
                    Sales Team &amp; Team Leader
                </td>
            </tr>
            <tr>
                <td style="padding: 16px 20px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.6;">
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280; width: 40%;"><strong>Team Name:</strong></td>
                            <td style="padding: 6px 0; color: #111827; font-weight: 600;">{{ $details['team_name'] ?? 'Primary Sales Team' }}</td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280;"><strong>Team Leader Name:</strong></td>
                            <td style="padding: 6px 0; color: #111827; font-weight: 600;">{{ $details['team_leader_name'] ?? '—' }}</td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280;"><strong>Team Leader Email:</strong></td>
                            <td style="padding: 6px 0; color: #111827;">{{ !empty($details['team_leader_email']) ? $details['team_leader_email'] : 'Not provided' }}</td>
                        </tr>
                        <tr>
                            <td style="padding: 6px 0; color: #6B7280;"><strong>Team Leader Mobile:</strong></td>
                            <td style="padding: 6px 0; color: #111827;">{{ !empty($details['team_leader_phone']) ? $details['team_leader_phone'] : 'Not provided' }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
        @endif

        @if(!empty($details['sales_executives']) && count($details['sales_executives']) > 0)
        <!-- Sales Executives List -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 12px; margin-bottom: 20px; overflow: hidden;">
            <tr>
                <td style="padding: 12px 20px; background: #F3F4F6; border-bottom: 1px solid #E5E7EB; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #374151;">
                    Sales Executives ({{ count($details['sales_executives']) }})
                </td>
            </tr>
            <tr>
                <td style="padding: 0;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size: 12px; line-height: 1.5; border-collapse: collapse;">
                        <thead>
                            <tr style="background: #F9FAFB; border-bottom: 1px solid #E5E7EB; text-align: left; color: #6B7280;">
                                <th style="padding: 10px 16px; font-weight: 600;">#</th>
                                <th style="padding: 10px 16px; font-weight: 600;">Name</th>
                                <th style="padding: 10px 16px; font-weight: 600;">User Code</th>
                                <th style="padding: 10px 16px; font-weight: 600;">Email</th>
                                <th style="padding: 10px 16px; font-weight: 600;">Mobile</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($details['sales_executives'] as $idx => $exec)
                                @if(!empty($exec['name']) || !empty($exec['email']) || !empty($exec['phone']))
                                <tr style="border-bottom: 1px solid #E5E7EB;">
                                    <td style="padding: 10px 16px; color: #9CA3AF;">{{ $loop->iteration }}</td>
                                    <td style="padding: 10px 16px; font-weight: 600; color: #111827;">{{ $exec['name'] ?? '—' }}</td>
                                    <td style="padding: 10px 16px; font-family: monospace; color: #4B5563;">{{ $exec['user_code'] ?? '—' }}</td>
                                    <td style="padding: 10px 16px; color: #4B5563;">{{ !empty($exec['email']) ? $exec['email'] : 'Not provided' }}</td>
                                    <td style="padding: 10px 16px; color: #4B5563;">{{ !empty($exec['phone']) ? $exec['phone'] : 'Not provided' }}</td>
                                </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>
        @endif

        @if(!empty($details['action_url']))
        <div style="text-align: center; margin-top: 24px;">
            <x-email.action :url="$details['action_url']" label="View Client in Lead Panther" />
        </div>
        @endif
    </div>
</x-email.layout>
