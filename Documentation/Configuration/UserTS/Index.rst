.. include:: ../../Includes.txt

.. _userts:

==========================
Backend User Configuration
==========================

.. _userts-access-mounts:

Access privileges and page mounts
=================================

.. _userts-access-mounts-rest:

REST API
--------

The REST API's write permissions are drawn from the authenticated backend user.
You can configure the user in the TYPO3 backend as any other user. We recommend
using a non-admin user with permissions limited to exactly the tables,
page mounts, and file storage that are required.

Authenticating admin users is also possible and slightly more performant.
However, it also comes with potential security risks.

.. _userts-access-mounts-cli:

CLI commands
------------

The write permissions of the CLI commands are drawn from the default `_cli_`
backend user.

.. _userts-conf:

UserTS Configuration
====================

Since calls to the Interest extension are not happening within a page scope,
extension-specific configurations are made using TypoScript in UserTS. Many
properties support :typoscript:`stdWrap`, so it is possible to configure
advanced data transformations.

.. _userts-accessing-metadata:

Accessing metadata
------------------

Both the CLI commands and REST endpoints support sending metadata alongside with
the record data. The metadata is common to the command or request, and it can
e.g. be used to set the storage PID depending on a criterion.

Here's an example using `market` metadata to configure the PID:

.. code-block:: typoscript

   tx_interest.persistence {
     storagePid {
       cObject = CASE
       cObject {
         key.data = field : metaData | market

         Denmark = TEXT
         Denmark.value = 1849

         Norway = TEXT
         Norway.value = 1814

         Sweden = TEXT
         Sweden.value = 1905
       }
     }
   }

.. _userts-properties:

UserTS properties
-----------------

UserTS configuration properties are set within `tx_interest` in the UserTS field
of a backend user or backend user group, or within a .userts file.

.. confval:: defaultWorkspace

   :Required: false
   :Type: string
   :Default: The :ref:`default workspace <confval-default-workspace>` in the
      extension configuration

   The :ref:`workspace <implementing-workspaces>` to use if a request doesn't
   include one: `live`, a workspace ID, or a workspace's API identifier.

.. confval:: persistence.hashedSubfolders

   :Required: false
   :Type: int | stdWrap
   :Default: 0

   The number of layers of subfolders to create within
   :typoscript:`fileUploadFolderPath`. Each folder is named using characters
   from a hash of the file name.

   If the file name is :file:`image.jpg` and :typoscript:`hashedSubfolders = 3`,
   the file will be saved in :file:`0/d/5/image.jpg` within
   :typoscript:`fileUploadFolderPath`.

.. confval:: persistence.fileUploadFolderPath

   :Required: true
   :Type: string (combined storage identifier) | stdWrap
   :Default: :typoscript:`1:tx_interest`

   The location where uploaded files will be stored.

.. confval:: persistence.storagePid

   :Required: false
   :Type: int | stdWrap
   :Default:

   The UID of the page where new records will be stored. Can also be supplied in
   the record data by setting the `pid` field to the page's remote ID.

.. confval:: relationOverrides.[table].[field]

   :Required: false
   :Type: bool | stdWrap

   If a field *is* or *isn't* wrongly a relation, this is your friend. Override
   whatever is in the TCA and whatever the extension itself thinks. Play God.

.. confval:: transformations.[table].[field]

   :Required: false
   :Type: stdWrap

   Transform the value of a field before it is written to the database. See
   :ref:`userts-transformations`.

.. _userts-transformations:

Transforming Field Values
-------------------------

Use :typoscript:`transformations` to change the value of any field using
:typoscript:`stdWrap`. The current value is the value from the record data. If
the record data doesn't include the field, the value is empty, and the field is
added to the record.

This example changes the header of content elements to uppercase and sets the
subheader using the `market` property in the metadata:

.. code-block:: typoscript

   tx_interest.transformations.tt_content {
     header.case = upper

     subheader {
       data = field : metaData | market
       noTrimWrap = |Market: ||
     }
   }

You can access these properties using :typoscript:`field`:

* `table`: The table name.
* `remoteId`: The remote ID.
* `language`: The language, or empty for the default language.
* `metaData`: The metadata, e.g. `metaData | market`.
* `data`: The original record data, e.g. `data | title`.

Transformations are not applied when a record is deleted.
