-- ============================================================
-- AADi Reminder System — Full Migration SQL
-- Run this in your NEW Supabase project's SQL Editor
-- ============================================================

-- 1. Members table
CREATE TABLE reminder_members (
    id                    SERIAL PRIMARY KEY,
    member_name           VARCHAR(255) NOT NULL,
    membership_id         VARCHAR(100) NOT NULL UNIQUE,
    membership_valid_till DATE,
    email_address         VARCHAR(255) NOT NULL,
    phone_no              VARCHAR(20),
    membership_plan       VARCHAR(50) DEFAULT 'Annual Membership',
    eligible_for_lifetime BOOLEAN DEFAULT FALSE,
    unsubscribed          BOOLEAN DEFAULT FALSE,
    reminder_30day_sent   TIMESTAMPTZ,
    reminder_15day_sent   TIMESTAMPTZ,
    reminder_7day_sent    TIMESTAMPTZ,
    reminder_1day_sent    TIMESTAMPTZ,
    reminder_expired_sent TIMESTAMPTZ,
    last_reminder_send    TIMESTAMPTZ,
    created_at            TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP
);

-- 2. Settings table
CREATE TABLE reminder_settings (
    setting_key   VARCHAR(50) PRIMARY KEY,
    setting_value TEXT
);

-- 3. Logs table
CREATE TABLE reminder_logs (
    id         SERIAL PRIMARY KEY,
    member_id  INTEGER REFERENCES reminder_members(id),
    interval   VARCHAR(20),
    status     VARCHAR(10),
    sent_at    TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    error_msg  TEXT
);

-- 4. Seed settings (your existing config + templates)
INSERT INTO reminder_settings (setting_key, setting_value) VALUES
('batch_delay', '2'),
('batch_size', '50'),
('flag_15day', '1'),
('flag_1day', '1'),
('flag_30day', '1'),
('flag_7day', '1'),
('flag_expired', '1'),
('mail_provider', 'graph'),
('sender_email', 'info@theaadi.org'),
('sender_name', 'AADi Team'),
('tpl_15day_body', '<p>Dear Dr. {{first_name}},

This is a reminder that your AADi Membership (ID: {{membership_id}}) will expire on {{valid_till}} — just 15 days away.

Please renew at your earliest convenience to avoid any disruption to your membership benefits.

If you need any assistance, please feel free to contact us.

Thank you for being a valued member of AADi.</p>'),
('tpl_15day_heading', 'Your AADi Membership Expires in 15 Days.'),
('tpl_15day_subject', '<p>AADi Membership Expiring in 15 Days – {{membership_id}}</p>'),
('tpl_1day_body', '<p>Dear Dr. {{first_name}},

This is your final reminder. Your AADi Membership (ID: {{membership_id}}) expires tomorrow on {{valid_till}}.

Please renew today to avoid losing access to your membership benefits.

If you need any assistance, please feel free to contact us immediately.

Thank you for being a valued member of AADi.</p>'),
('tpl_1day_heading', 'Your AADi Membership Expires Tomorrow!'),
('tpl_1day_subject', '<p>Final Reminder: AADi Membership Expires Tomorrow – {{membership_id}}</p>'),
('tpl_30day_body', '<p>Dear<strong> Dr. {{first_name}}</strong>,

We hope you are doing well.
This is an early reminder that your AADi Membership<strong> (ID: {{membership_id}}) will expire on {{valid_till}}</strong>.

You have 30 days remaining. Renewing early ensures uninterrupted access to all member privileges.

If you need any assistance, please feel free to contact us.

Thank you for being a valued member of AADi.</p>'),
('tpl_30day_heading', 'Your AADi Membership Expires in 30 Days.'),
('tpl_30day_subject', '<p>AADi Membership Expiring in 30 Days – {{membership_id}}</p>'),
('tpl_7day_body', '<p>Dear Dr. {{first_name}},

This is an urgent reminder that your AADi Membership (ID: {{membership_id}}) will expire on {{valid_till}} — only 7 days remaining.

Please renew immediately to continue enjoying all member privileges without interruption.

If you need any assistance, please feel free to contact us.

Thank you for being a valued member of AADi.</p>'),
('tpl_7day_heading', 'Your AADi Membership Expires in 7 Days!'),
('tpl_7day_subject', '<p>Urgent: AADi Membership Expiring in 7 Days – {{membership_id}}</p>'),
('tpl_expired_body', '<p><span style="color: rgb(0, 0, 0);">Dear </span><strong style="color: rgb(0, 0, 0);">{{full_name}},</strong></p><p><span style="color: rgb(0, 0, 0);">This is a reminder that your </span><strong style="color: rgb(0, 0, 0);">AADi membership is</strong> <strong>expired on {{valid_till}}.
</strong><strong style="color: rgb(0, 0, 0);">Your Renewal Eligibility:</strong></p><p><strong style="color: rgb(0, 0, 0);">Membership Type: </strong><span style="color: rgb(0, 0, 0);">{{membership_plan}}</span></p><p><strong style="color: rgb(0, 0, 0);">Membership Fee:</strong></p><p><span style="color: rgb(0, 0, 0);">• Annual Membership: </span><strong style="color: rgb(0, 0, 0);">₹5,000+18% GST = ₹5900</strong></p><p><strong style="color: rgb(0, 0, 0);">Or</strong></p><p><span style="color: rgb(0, 0, 0);">• Lifetime Membership: </span><strong style="color: rgb(0, 0, 0);">₹20,000 + 18% GST = ₹23,600</strong>
</p><p><br></p><p><span style="color: rgb(0, 0, 0);">Kindly complete your renewal. As a membership is expired, a fresh application will be required as per the membership policy. To complete your renewal process, we kindly request you to proceed with the payment through bank transfer. </span></p><p><br></p><p><span style="color: rgb(0, 0, 0);">Below are the bank details:  </span></p><p><span style="color: rgb(0, 0, 0);">Account Name: ASSOCIATION OF AESTHETIC DOCTORS </span></p><p><span style="color: rgb(0, 0, 0);">Account Number: 50200112088389 </span></p><p><span style="color: rgb(0, 0, 0);">IFSC Code: HDFC0001752 </span></p><p><span style="color: rgb(0, 0, 0);">Bank: HDFC Bank </span></p><p><br></p><p><span style="color: rgb(0, 0, 0);">For any assistance, please feel free to contact:</span></p><p><strong style="color: rgb(0, 0, 0);">Dr. Mili Sinha</strong><span style="color: rgb(0, 0, 0);"> – 9971638622</span></p><p><strong style="color: rgb(0, 0, 0);">Dr. Tanushree</strong><span style="color: rgb(0, 0, 0);"> </span><strong style="color: rgb(0, 0, 0);">Tripathi </strong><span style="color: rgb(0, 0, 0);">– 8377886170</span></p><p><span style="color: rgb(0, 0, 0);">You can log in to your AADi account to view your membership details and validity:</span></p><p><a href="https://www.theaadi.org/" target="_blank" style="color: rgb(0, 0, 0);"><u>https://www.theaadi.org</u></a></p><p><br></p><p><span style="color: rgb(0, 0, 0);">Thank you for being a valued member of AADi. We look forward to your continued association.</span></p>'),
('tpl_expired_heading', 'Your AADi Membership Has Expired.'),
('tpl_expired_subject', 'Your AADi Membership Has Expired – {{membership_id}}'),
('tpl_logo_path', 'https://ruwuxoydbdfzhnixjvmz.supabase.co/storage/v1/object/public/assets/AADi.jpg'),
('tpl_single_body', '<p><span style="color: rgb(0, 0, 0);">Dear </span><strong style="color: rgb(0, 0, 0);">{{full_name}},</strong></p><p><span style="color: rgb(0, 0, 0);">This is a reminder that your </span><strong style="color: rgb(0, 0, 0);">AADi membership is due for renewal on {{valid_till}}.</strong></p><p><strong style="color: rgb(0, 0, 0);">Your Renewal Eligibility:</strong></p><p><strong style="color: rgb(0, 0, 0);">Membership Type: </strong><span style="color: rgb(0, 0, 0);">{{membership_plan}}</span></p><p><strong style="color: rgb(0, 0, 0);">Membership Fee:</strong></p><p><span style="color: rgb(0, 0, 0);">• Annual Membership: </span><strong style="color: rgb(0, 0, 0);">₹5,000+18% GST = ₹5900</strong></p><p><strong style="color: rgb(0, 0, 0);">Or</strong></p><p><span style="color: rgb(0, 0, 0);">• Lifetime Membership: </span><strong style="color: rgb(0, 0, 0);">₹20,000 + 18% GST = ₹23,600</strong></p><p><br></p><p><span style="color: rgb(0, 0, 0);">Kindly complete your renewal </span><strong style="color: rgb(0, 0, 0);">before the expiry date</strong><span style="color: rgb(0, 0, 0);">. Once a membership expires, a fresh application will be required as per the membership policy. To complete your renewal process, we kindly request you to proceed with the payment through bank transfer. </span></p><p><br></p><p><span style="color: rgb(0, 0, 0);">Below are the bank details:  </span></p><p><span style="color: rgb(0, 0, 0);">Account Name: ASSOCIATION OF AESTHETIC DOCTORS </span></p><p><span style="color: rgb(0, 0, 0);">Account Number: 50200112088389 </span></p><p><span style="color: rgb(0, 0, 0);">IFSC Code: HDFC0001752 </span></p><p><span style="color: rgb(0, 0, 0);">Bank: HDFC Bank </span></p><p><br></p><p><span style="color: rgb(0, 0, 0);">For any assistance, please feel free to contact:</span></p><p><strong style="color: rgb(0, 0, 0);">Dr. Mili Sinha</strong><span style="color: rgb(0, 0, 0);"> – 9971638622</span></p><p><strong style="color: rgb(0, 0, 0);">Dr. Tanushree</strong><span style="color: rgb(0, 0, 0);"> </span><strong style="color: rgb(0, 0, 0);">Tripathi </strong><span style="color: rgb(0, 0, 0);">– 8377886170</span></p><p><span style="color: rgb(0, 0, 0);">You can log in to your AADi account to view your membership details and validity:</span></p><p><a href="https://www.theaadi.org/" target="_blank" style="color: rgb(0, 0, 0);"><u>https://www.theaadi.org</u></a></p><p><br></p><p><span style="color: rgb(0, 0, 0);">Thank you for being a valued member of AADi. We look forward to your continued association.</span></p>'),
('tpl_single_subject', 'AADi Membership Reminder – {{membership_id}}'),
('tpl_site_enabled', '0'),
('tpl_site_label', 'Check out our site'),
('tpl_site_url', 'http://localhost/aadi/reminder'),
('tpl_social_facebook', '#'),
('tpl_social_facebook_enabled', '0'),
('tpl_social_instagram', '#'),
('tpl_social_instagram_enabled', '0'),
('tpl_social_linkedin', '#'),
('tpl_social_linkedin_enabled', '0');
