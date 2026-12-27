<?php
/**
 * Email settings. Copy this file to config/mail.local.php and fill it in.
 * mail.local.php holds a password: do not commit it.
 *
 * Gmail: turn on 2-Step Verification, create an "App password" (Google Account > Security),
 * and use that 16-character password below (not your normal Gmail password).
 */
const MAIL_SMTP_HOST = 'smtp.gmail.com';
const MAIL_SMTP_PORT = 587;                       // 587 (STARTTLS) or 465 (SSL)
const MAIL_SMTP_USER = 'yourteam@gmail.com';
const MAIL_SMTP_PASS = 'xxxx xxxx xxxx xxxx';
const MAIL_FROM      = 'yourteam@gmail.com';
const MAIL_FROM_NAME = 'BioLoop';
