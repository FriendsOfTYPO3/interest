.. include:: ../../Includes.txt

.. _extension-conf:

=======================
Extension Configuration
=======================

The extension configuration is global and affects the Interest extension across
the entire TYPO3 instance.

You can edit these configurations by:

* Going to the *Settings* module in the TYPO3 Backend and clicking *Extension*
  *Configuration*. Scroll down until you find *interest* and click it to open
  the editing form.
* By setting environment variables.

.. _extension-conf-properties:

Properties
==========

.. _extension-conf-properties-rest:

REST
----

.. confval:: URL Entry Point

   :Required: true
   :Type: string
   :Default: rest
   :Key: `entryPoint`
   :Environment variable: `APP_INTEREST_ENTRY_POINT`

   If you would like to make REST calls to `https://example.org/entrypoint/...`,
   the value here should be set to "entrypoint".

.. confval:: Token lifetime

   :Required: false
   :Type: int
   :Default: 86400
   :Key: `tokenLifetime`
   :Environment variable: `APP_INTEREST_TOKEN_TTL`

   The authentication token's lifetime in seconds. Zero means no expiry.

.. _extension-conf-properties-behavior:

Behavior
--------

.. confval:: Default Workspace

   :Required: false
   :Type: string
   :Default: live
   :Key: `defaultWorkspace`
   :Environment variable: `APP_INTEREST_DEFAULT_WORKSPACE`

   The :ref:`workspace <implementing-workspaces>` to use if a request doesn't
   include one: `live`, a workspace ID, or a workspace's API identifier.

   You can override this for a backend user or group with the UserTS property
   `tx_interest.defaultWorkspace`. This is necessary for users who don't have
   access to the live workspace, but to multiple other workspaces, unless every
   request includes a workspace.

.. confval:: Handle Empty Files

   :Required: true
   :Type: int
   :Default: 0
   :Key: `handleEmptyFile`

   How to handle files that are empty. Available options are:

   **0**
      Treat as any other file. You can also use this option if you want to
      handle empty files with a custom event handler for
      :php:`\FriendsOfTYPO3\Interest\DataHandling\Operation\Event\RecordOperationSetupEvent`.
      Just make sure your event handler is executed after
      :php:`\FriendsOfTYPO3\Interest\DataHandling\Operation\Event\Handler\PersistFileData`.
   **1**
      Stop processing the record. This might result in pending relation records
      that will never be resolved in the database, but if that's OK for you it
      won't cause any issues.
   **2**
      Fail. The operation will be treated as failed and returns an error.

.. confval:: Handle Existing Files

   :Required: true
   :Type: string from :php:`\TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior`
   :Default: cancel
   :Key: `handleExistingFile`

   How to handle files that already exist in the filesystem when a file is
   created. Uses the same
   configuration options as :php:`\TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior`:

   **cancel**
      Fail with exception.
   **rename**
      Rename the new file.
   **replace**
      Replace the existing file. The new file is temporarily stored in the
      folder :file:`_temp_` within the
      :ref:`file upload folder <confval-persistence-fileuploadfolderpath>`. The
      folder is created if it doesn't exist.

.. _extension-conf-properties-log:

Log
---

Logging of REST calls, including request and response data and execution time.

.. confval:: Enable logging

   :Required: false
   :Type: int
   :Default: 0
   :Key: `log`
   :Environment variable: `APP_INTEREST_LOG`

   Enable logging and specify where to log. Available values:

   **0**
      Disabled. No logging.
   **1**
      Log the execution time in milliseconds in the response header
      `x-typo3-interest-ms`.
   **2**
      Log the execution time, request, and response in the database table
      `tx_interest_log`.
   **3**
      Log in both response headers and database.

.. confval:: Logging threshold

   :Required: false
   :Type: int
   :Default: 0
   :Key: `logMs`
   :Environment variable: `APP_INTEREST_LOG_MS`

   The execution time in milliseconds above which logging is enabled.

.. confval:: Delete log entries after

   .. versionadded:: 4.4

   :Required: false
   :Type: int
   :Default: 0
   :Key: `logDays`
   :Environment variable: `APP_INTEREST_LOG_DAYS`

   The number of days to keep entries in the database log. Older entries are
   deleted when a new entry is added. By default, they are kept until you delete
   them yourself.

   The log contains the complete requests, so we recommend setting this if you
   use database logging.

.. confval:: Log credentials

   :Required: false
   :Type: bool
   :Default: 0
   :Key: `logCredentials`
   :Environment variable: `APP_INTEREST_LOG_CREDENTIALS`

   By default, credentials are replaced with `[redacted]` in the database log.
   This applies to authorization headers, cookies, and the token returned when
   authenticating. The authorization scheme is kept, e.g. `Basic [redacted]`.

   Enable this option to log them unchanged, e.g. to debug what an external
   source is sending.

   .. warning::

      When enabled, anyone with access to the database can read passwords and
      valid tokens from the log. Only enable this option temporarily, and
      delete the entries in the table `tx_interest_log` when you are done,
      without waiting for them to be deleted automatically.
      Entries that are already logged are not redacted when you disable it.
