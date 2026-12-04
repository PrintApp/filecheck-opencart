<?php
$_['heading_title']           = 'Filecheck';
$_['text_extension']          = 'Extensions';
$_['text_home']               = 'Home';
$_['text_edit']               = 'Edit Filecheck Settings';
$_['text_enabled']            = 'Enabled';
$_['text_disabled']           = 'Disabled';
$_['text_success']            = 'Filecheck settings saved successfully.';
$_['text_connection_test']    = 'Connection Test';
$_['text_connection_success'] = 'Connection successful! Your API keys are valid.';
$_['text_select']             = '-- Select --';
$_['text_none']               = 'None (Disabled)';
$_['text_global']             = 'Use Global Default';
$_['text_workflow']           = 'Workflow';
$_['text_connector']          = 'Connector (Optional)';

$_['entry_status']            = 'Status';
$_['entry_pk']                = 'Publishable Key';
$_['entry_sk']                = 'Secret Key';
$_['entry_agent_id']          = 'Agent ID (Optional)';
$_['entry_api_url']           = 'API Base URL';
$_['entry_workflow']          = 'Default Workflow';

$_['button_save']             = 'Save Settings';
$_['button_cancel']           = 'Cancel';
$_['button_test']             = 'Test Connection';

$_['help_pk']                 = 'Your Filecheck Publishable Key (pk_live_... or pk_test_...).';
$_['help_sk']                 = 'Your Filecheck Secret Key (sk_live_... or sk_test_...). Never share this.';
$_['help_agent_id']           = 'Optional sub-tenant / agent identifier.';
$_['help_api_url']            = 'Override for development. Default: https://api.filecheck.io';
$_['help_workflow']           = 'Default workflow applied to products that use the global setting.';

$_['error_permission']        = 'You do not have permission to modify Filecheck settings.';
$_['error_keys_required']     = 'Both Publishable Key and Secret Key are required.';

// Artwork after checkout
$_['entry_artwork_timing']    = 'When to Collect Artwork';
$_['text_timing_checkout']    = 'At checkout (before add to cart)';
$_['text_timing_either']      = 'Optional, or after checkout';
$_['text_timing_after_order'] = 'After checkout only';
$_['help_artwork_timing']     = 'Customers who pay without uploading get a link to your Filecheck upload page. Products can override the default.';
$_['entry_upload_email']      = 'Upload Link Email';
$_['help_upload_email']       = 'Once an order that still needs artwork is confirmed, email the customer an "Upload your artwork" link through your store mail settings. The link also shows on the customer\'s order page.';
