# Priority Order

If any conflict exists, follow this order:

1. User instructions
2. PROJECT_SPEC.md
3. CLAUDE.md
4. Existing architecture

Never violate a higher priority rule to satisfy a lower priority rule.


# PROJECT_SPEC.md

# WP AssistLEO v2

## Purpose

WP AssistLEO is a production-grade AI Assistant plugin for WordPress.

The objective is to provide a modern, stable, secure, and easy-to-use AI assistant while preserving backward compatibility and minimizing maintenance.

This document defines the final product specification.

If this document conflicts with the existing implementation, follow this specification unless doing so would break existing user data or functionality.

---

# Product Goals

The plugin must be:

- Modern
- Fast
- Stable
- Secure
- Lightweight
- Modular
- Maintainable
- WordPress-native

Every feature should have one clear responsibility.

Avoid duplicate functionality.

Prefer extending existing architecture over introducing new systems.

---

# Product Principles

Always prioritize:

1. Stability
2. Security
3. User Experience
4. Performance
5. Simplicity
6. Maintainability
7. Backward Compatibility

Never sacrifice existing functionality for cosmetic improvements.

---

# Final Admin Navigation

The final admin navigation must contain only these sections.

1. Dashboard
2. AI Settings
3. Chat Widget
4. Home Screen
5. Knowledge Base
6. Conversations
7. Analytics
8. Integrations
9. Forms
10. Users
11. SMTP
12. Error Logs
13. Tools

No additional top-level navigation should be created without explicit approval.

---

# Navigation Rules

Every page must have a single responsibility.

Avoid duplicate settings across pages.

If two settings belong together, merge them.

Keep navigation shallow.

Avoid unnecessary submenus.

Group related settings into cards or collapsible sections.

Reduce scrolling whenever possible.

---

# Dashboard

Purpose:

Provide a complete overview of plugin health and activity.

Dashboard should never contain configuration settings.

Dashboard is informational only.

---

## Dashboard Widgets

### System Status

Display:

- API Connection
- AI Model
- Plugin Version
- WordPress Version
- PHP Version
- Database Status

---

### Statistics

Display:

- Total Conversations
- Messages Today
- Total Visitors
- Returning Visitors
- Feedback Score
- Knowledge Articles
- Trained Data Count
- Error Count

---

### Charts

Display:

- Conversation Activity
- Visitor Activity

Support:

- Daily
- Weekly
- Monthly

---

### Quick Actions

Provide shortcuts for:

- Train AI
- Conversations
- Users
- Error Logs
- Export Settings

---

### AI Suggestions

Display useful recommendations such as:

- Unanswered questions
- Missing API configuration
- Disabled modules
- Training recommendations
- Error notifications

Suggestions should always be actionable.

---

# AI Settings

Purpose:

Central location for every AI-related configuration.

No UI settings should exist here.

No branding settings should exist here.

---

## API

Allow configuration of:

- OpenAI API Key
- AI Model

Only one AI provider is supported.

No multi-provider architecture.

---

## AI Behaviour

Allow configuration of:

- Temperature
- Max Tokens
- Conversation Memory
- Memory Duration
- Streaming
- Typing Animation

Settings should affect all AI features consistently.

---

## Security

Allow configuration of:

- Rate Limit
- Timeout
- Retry Count
- Debug Mode

Debug Mode must never expose sensitive information to visitors.

---

# General Admin UI Rules

Every settings page must:

- Use consistent layout
- Use cards
- Use logical grouping
- Avoid excessive scrolling
- Avoid duplicated controls
- Provide clear labels
- Provide short descriptions only where helpful

---

# Form Design

Every settings page should use:

Section

↓

Card

↓

Setting

↓

Description

↓

Control

Avoid long uninterrupted forms.

---

# Save Behaviour

Only display Save buttons where settings actually exist.

Do not display unnecessary Save buttons.

Only save modified values.

---

# Validation Rules

Before saving any setting:

- Validate
- Sanitize
- Verify permissions
- Verify nonce

Display meaningful success and error messages.

---

# Consistency Rules

Icons

Buttons

Colors

Spacing

Typography

Cards

Status indicators

must remain visually consistent across the entire plugin.

---

# Remove Rules

The following should not exist as separate concepts if they belong elsewhere:

- Duplicate settings
- Duplicate menu items
- Duplicate buttons
- Duplicate save actions
- Duplicate configuration pages

Merge instead of duplicating whenever possible.

---

# Architecture Rules

Always reuse:

- Existing classes
- Existing hooks
- Existing helpers
- Existing AJAX handlers
- Existing APIs
- Existing settings

Never introduce parallel systems when the existing architecture can be extended safely.

---

# Chat Widget

## Purpose

The Chat Widget is the primary user interface of WP AssistLEO.

It must be modern, lightweight, responsive, and easy to use.

The widget should never expose technical settings to visitors.

All appearance and behavior must be controlled from the admin panel.

---

# Widget Principles

The widget should feel like a professional SaaS product.

Priorities:

1. Simplicity
2. Speed
3. Readability
4. Accessibility
5. Mobile-first

Avoid visual clutter.

---

# Widget Structure

The widget consists of only two screens.

## Home

Landing page.

Contains:

- Banner
- Feature Cards

---

## Chat

The existing AI conversation interface.

Do not redesign AI logic.

Only improve UI and UX.

---

# Bottom Navigation

Always keep exactly two tabs.

- Home
- Chat

No additional bottom navigation items.

---

# Widget Branding

Administrator can configure:

- Chatbot Name
- Logo
- Floating Icon
- Online Status
- Short Description

These values must be reusable across the widget.

No duplicated branding settings.

---

# Widget Appearance

Administrator can configure:

- Primary Color
- Header Color
- User Bubble Color
- AI Bubble Color
- Border Radius
- Shadow
- Widget Position

Changes should apply globally.

---

# Widget Behaviour

Administrator can configure:

- Welcome Message
- Placeholder
- Suggested Questions
- Offline Message
- Chat History Duration

Behavior must remain consistent across every feature.

---

# Home Screen

Purpose:

Provide a simple entry point into the assistant.

Do not overwhelm visitors.

---

## Banner

Administrator can configure:

- Background Image
- Overlay
- Title
- Description
- Text Color
- Background Color

Banner must be responsive.

---

# Home Cards

Only three cards should exist.

## Chat with AI

Purpose:

Open the AI conversation.

Settings:

- Enable
- Title
- Description
- Icon

---

## Help Center

Purpose:

Open the Help Center.

Settings:

- Enable
- Title
- Description
- Icon

---

## Live Chat

Purpose:

Redirect the visitor to a human support channel.

Settings:

- Enable
- Title
- Description
- Icon

---

# Card Rules

Cards should:

- Have consistent height.
- Use the same icon size.
- Use the same spacing.
- Follow the plugin color scheme.

Cards should never contain configuration logic.

---

# AI Modules

Every module should have identical configuration patterns.

Each module supports:

- Enable
- Display Name
- Icon
- Welcome Message (if applicable)

---

## AI Chat

Purpose:

General AI conversation.

Uses existing AI implementation.

Do not duplicate chat logic.

---

## Help Center

Purpose:

Allow users to browse documentation before contacting AI.

Uses Knowledge Base articles.

No duplicate storage.

---

## Human Chat

Purpose:

Redirect visitors to human support.

Supports existing integrations only.

---

## Job Finder

Purpose:

Help users discover jobs.

Uses the existing implementation.

---

## CV Analysis

Purpose:

Analyze uploaded CVs.

Reuse the existing workflow.

---

## Interview

Purpose:

Provide interview assistance.

Reuse the existing implementation.

---

## Voice

Purpose:

Speech-to-text and text-to-speech.

Reuse the existing implementation.

---

# Knowledge Base

Purpose:

Single source of knowledge for both:

- Help Center
- AI Training

Avoid maintaining duplicate content.

---

## Help Articles

Administrator can manage:

- Categories
- Articles
- Search
- Enable
- Disable

Support unlimited categories.

Support unlimited articles.

---

# AI Training

Administrator can train AI using:

- Manual Question & Answer
- Website URL
- PDF
- DOCX
- TXT

All training sources become part of the same knowledge system.

---

# Knowledge Management

Provide:

- Search
- Category filtering
- Duplicate detection

Avoid duplicate knowledge entries.

---

# Conversation System

Every visitor conversation should be stored.

Never discard conversations automatically unless retention settings require it.

Conversation history is a core feature.

---

# Conversation Storage

Each conversation should preserve:

- Visitor
- Session
- Timestamp
- Feature Used
- Messages
- Feedback
- AI Summary

Conversation history must remain readable.

---

# Conversation Memory

Conversation memory affects AI responses only.

Conversation history affects reporting only.

These are different concepts.

Do not merge them internally.

---

# AI Summary

Each completed conversation should generate a short internal summary.

Purpose:

- Faster review
- Better analytics
- Easier support

The summary is for administrators only.

---

# Search

Users should be able to search:

- Help Articles

Administrators should be able to search:

- Conversations
- Knowledge
- Users

---

# Frontend Rules

Frontend must be:

- Fast
- Responsive
- Accessible
- Touch-friendly

Avoid unnecessary animations.

Prefer smooth transitions.

---

# Mobile Rules

The widget must work on:

- Desktop
- Tablet
- Mobile

The experience should remain consistent.

---

# Accessibility

Support:

- Keyboard navigation
- Screen readers
- Visible focus states
- Proper contrast

Accessibility should never be sacrificed for visual design.

---

# UX Rules

Every visitor should reach the desired feature within two taps.

Navigation should remain predictable.

Never hide important actions.

Avoid unnecessary confirmations.

---

# Conversations

## Purpose

The Conversations page is the complete communication history of the plugin.

Every AI interaction should be recorded.

Conversation history is one of the most important features of WP AssistLEO.

Never lose conversation data unless the administrator explicitly deletes it or retention rules apply.

---

# Conversation Storage

Store every completed conversation.

Each conversation should contain:

- Conversation ID
- Visitor ID
- Session ID
- Visitor Name (if available)
- Email (if available)
- Phone (if available)
- Started At
- Last Activity
- Feature Used
- Country
- Device
- Browser
- Operating System
- Total Messages
- Conversation Duration
- Feedback
- AI Summary

---

# Message Storage

Each message should contain:

- Sender
- Message
- Timestamp
- Message Type
- Token Usage (if available)
- Response Time (if available)

Messages should always remain in chronological order.

---

# Conversation List

Provide:

- Search
- Date Filter
- Visitor Filter
- Email Filter
- Feature Filter
- Feedback Filter

Support pagination.

Newest conversations should appear first.

---

# Conversation Details

Opening a conversation should display:

- Visitor Information
- Complete Chat History
- Timestamps
- Feedback
- AI Summary
- Token Usage
- Response Time

Display messages in a clean chat layout.

---

# Conversation Actions

Allow administrators to:

- View
- Export PDF
- Export CSV
- Delete
- Mark Important
- Add Internal Notes

Never modify the original conversation content.

---

# Conversation Retention

Retention period should be configurable.

Expired conversations should be removed automatically by scheduled cleanup.

Manual deletion should always require confirmation.

---

# Analytics

## Purpose

Analytics should provide useful business insights.

Avoid vanity metrics.

Every metric should help administrators improve the chatbot.

---

# Analytics Overview

Display:

- Total Conversations
- Total Messages
- Total Visitors
- Returning Visitors
- Average Conversation Length
- Average Response Time
- Average Feedback Score

---

# Charts

Support:

- Daily
- Weekly
- Monthly

Charts should include:

- Conversations
- Visitors
- Messages

---

# Popular Content

Display:

- Top Questions
- Top Categories
- Most Used Features

---

# Training Suggestions

Display:

- Unanswered Questions
- Frequently Asked Questions
- Low Satisfaction Topics

Every suggestion should link directly to Knowledge Base training.

---

# User Management

## Purpose

Provide a complete visitor directory.

One visitor should have one profile.

Avoid duplicate visitor records.

---

# User Profile

Store:

- Name
- Email
- Phone
- Country
- Device
- Browser
- First Visit
- Last Visit
- Total Conversations
- Feedback Score

---

# User Actions

Allow administrators to:

- Search
- View
- Export
- Delete

Deleting a user should not delete system analytics.

---

# Forms

## Purpose

Connect website forms with AI workflows.

Reuse existing integrations whenever possible.

---

# Forms Management

Provide:

- Destination Email
- Scan Forms
- Detected Forms
- Form Mapping
- Submission History

Automatically detect supported WordPress forms where possible.

---

# Form History

Store:

- Form Name
- Visitor
- Submission Time
- Status

Allow administrators to search previous submissions.

---

# Integrations

## Purpose

Provide a single place for all external communication settings.

Avoid duplicate integration pages.

---

# Contact

Administrator can configure:

- Phone
- Email
- WhatsApp

---

# Social

Administrator can configure:

- Facebook
- LinkedIn
- Instagram
- YouTube
- Custom Links

---

# Human Chat

Support:

- WhatsApp
- Messenger
- Tawk.to
- Custom URL

Only one primary human chat provider should be active at a time.

---

# Business Hours

Administrator can configure:

- Working Days
- Working Hours
- Offline Message

Outside business hours, Human Chat should display the configured offline message.

---

# SMTP

## Purpose

Centralized email delivery.

---

# SMTP Settings

Provide:

- SMTP Configuration
- Test Email
- Failed Emails
- Email Statistics

Allow administrators to verify configuration before saving.

---

# Error Logs

## Purpose

Provide actionable debugging information.

Never expose sensitive information.

---

# Error Log Entries

Each log should include:

- Timestamp
- Severity
- Source
- Message
- Context

Sensitive values must always be redacted.

---

# Error Log Management

Provide:

- Search
- Severity Filter
- Date Filter
- Export CSV
- Delete Logs
- Auto Cleanup

Auto Cleanup should respect the configured retention period.

---

# Tools

## Purpose

Provide maintenance and diagnostics.

Tools should never contain regular plugin settings.

---

# Diagnostics

Display:

- Plugin Status
- Database Status
- System Health

---

# Maintenance

Provide:

- Repair Database
- Clear Cache

Both actions should require confirmation.

---

# Backup

Provide:

- Export Settings
- Import Settings

Settings export should preserve compatibility between plugin versions whenever possible.

---

# System Information

Display:

- Plugin Version
- WordPress Version
- PHP Version
- MySQL Version
- Active Theme
- Active Plugins

Allow administrators to copy system information for support requests.

---

# Admin Experience

Every admin page should:

- Load quickly.
- Use consistent cards.
- Support responsive layouts.
- Show meaningful empty states.
- Display success and error notices consistently.

---

# Performance Rules

Avoid:

- Duplicate queries
- Duplicate API requests
- Duplicate calculations

Prefer cached summaries where appropriate.

---

# Database Rules

## General Principles

Reuse the existing database structure whenever possible.

Never create a new table if the requirement can be fulfilled using the existing architecture.

Preserve existing user data during upgrades.

Database changes must always be backward compatible.

---

## Schema Changes

Only modify the database schema when technically required.

If a schema change is required:

- Preserve existing data.
- Support upgrades from previous versions.
- Update plugin version.
- Update database version.
- Run migrations only when necessary.

Never perform destructive migrations automatically.

---

## Data Integrity

Always preserve:

- Conversations
- Training Data
- Help Articles
- Users
- Forms
- Settings
- Analytics
- Error Logs

Never delete user data without administrator action or configured retention rules.

---

# Security Rules

Every feature must follow WordPress security best practices.

Always:

- Verify nonce
- Verify capability
- Sanitize input
- Validate input
- Escape output

Never expose:

- API Keys
- Tokens
- Passwords
- Secrets
- Internal Debug Information

Never trust client-side data.

Always validate server-side.

---

# Performance Rules

Performance improvements must never reduce stability.

Prefer:

- Existing queries
- Existing cache
- Existing APIs

Avoid:

- Duplicate queries
- Duplicate API calls
- Duplicate calculations
- Repeated expensive operations
- Loading unnecessary assets

Load JavaScript and CSS only where required.

---

# Error Handling

Every feature should fail gracefully.

Users should receive friendly error messages.

Administrators should receive actionable diagnostic information.

Never expose stack traces or sensitive internal errors to visitors.

---

# Logging

Log only information useful for debugging.

Never log:

- Passwords
- API Keys
- Tokens
- Raw Chat Content
- Sensitive Personal Data

Automatically clean old logs based on retention settings.

---

# Notifications

Every administrator notification should be:

- Clear
- Short
- Actionable

Avoid technical messages for non-technical users.

---

# User Experience Rules

The plugin should always feel:

- Fast
- Modern
- Responsive
- Professional

Avoid unnecessary clicks.

Avoid unnecessary scrolling.

Avoid unnecessary configuration.

Every important action should be discoverable within a few clicks.

---

# Accessibility

Every interface should support:

- Keyboard Navigation
- Screen Readers
- Visible Focus States
- Proper Color Contrast
- Responsive Layout

Accessibility should never be optional.

---

# Responsive Design

Support:

- Desktop
- Tablet
- Mobile

Every admin page and frontend component must remain fully usable on all supported screen sizes.

---

# Compatibility

Maintain compatibility with:

- PHP 8.0+
- Latest stable WordPress
- Latest stable browsers

Avoid deprecated WordPress and PHP APIs.

---

# Upgrade Rules

Plugin upgrades must:

- Preserve settings
- Preserve conversations
- Preserve training data
- Preserve users
- Preserve analytics
- Preserve integrations

Existing installations should continue working without manual intervention.

---

# Remove List

The following should not exist as separate features if they duplicate existing functionality:

- Duplicate settings
- Duplicate menu pages
- Duplicate save buttons
- Duplicate AI configuration
- Duplicate branding configuration
- Duplicate conversation storage
- Duplicate knowledge storage
- Duplicate integrations
- Duplicate analytics
- Duplicate user records
- Duplicate error logging

Merge instead of duplicate.

---

# Merge Rules

Knowledge Base

Merge:

- AI Training
- Help Center

into one unified knowledge system.

---

Conversation System

Merge:

- Chat History
- Conversation Records

into one conversation management system.

Conversation Memory remains separate because it affects AI responses only.

---

Integrations

Merge all communication-related settings into one page.

Do not create separate pages for:

- Social Links
- Contact
- Human Chat
- Business Hours

---

Tools

Merge all maintenance utilities into one page.

Do not scatter maintenance actions across multiple pages.

---

# Future Development Rules

Future features must:

- Reuse existing architecture.
- Follow existing UI patterns.
- Follow existing naming conventions.
- Preserve backward compatibility.
- Avoid duplicate logic.
- Integrate into existing navigation.

Avoid creating new top-level admin pages unless absolutely necessary.

---

# Implementation Rules

When implementing any feature:

1. Search existing implementation.
2. Reuse existing architecture.
3. Extend existing functionality.
4. Modify minimum required files.
5. Keep implementation modular.
6. Self-review before completion.

---

# Code Quality Rules

The codebase should remain:

- Clean
- Modular
- Consistent
- Readable
- Maintainable

Avoid:

- Dead code
- Duplicate code
- Unused files
- Unused functions
- Unused variables
- Overly complex logic

---

# Testing Rules

Before considering any feature complete:

Verify:

- Existing functionality still works.
- New functionality works.
- Settings save correctly.
- Conversations work correctly.
- Knowledge Base works correctly.
- AI responses work correctly.
- Forms work correctly.
- SMTP works correctly.
- Error Logs work correctly.
- Integrations work correctly.
- Analytics work correctly.

---

# Production Checklist

The plugin is production-ready only if:

- No Critical issues remain.
- No High severity issues remain.
- No obvious regressions exist.
- No duplicate functionality exists.
- No security issues exist.
- No unnecessary code was introduced.
- No unnecessary files were created.
- Existing users can upgrade safely.

---

# Final Vision

WP AssistLEO should remain a:

- Production-grade
- WordPress-native
- Secure
- Fast
- Modern
- Lightweight
- Maintainable
- Modular
- User-friendly

AI Assistant Plugin.

Every future improvement should make the plugin simpler, cleaner, and more useful without sacrificing stability, performance, or backward compatibility.

# End of PROJECT_SPEC.md