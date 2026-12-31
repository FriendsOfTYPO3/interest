.. include:: ../../Includes.txt

.. _implementing-cli:

================
Command Line API
================

..  contents::
    :local:
    :depth: 2

.. _implementing-cli-authentication:

Authentication
--------------

Operations performed using the CLI endpoints are all authenticated using the
default `_cli_` backend user.

.. _implementing-cli-commonoptions:

Common options
--------------

Some commands share CLI options. These are explained here.

.. confval:: -b | --batch

   :Name: `--batch`
   :Shortcut: `-b`
   :Type: boolean

   Enables batch operations. The `REMOTE_ID` argument will be ignored, but has
   to be set to some string to avoid errors.

   With this option enabled, the data JSON string's first level is an array of
   record data with the key set to the record's remote ID.

   .. code-block:: bash

      typo3 interest:create pages ignoredRemoteId --batch --data='{"newPage1":{"title":"Test Name","pid":"siteRootPage"},"newPage2":{...}}'

.. confval:: -d | --data

   :Name: `--data`
   :Shortcut: `-d`
   :Type: JSON string

   Record data as a JSON string. This string can also be piped in.

   .. code-block:: bash

      # These commands have identical results.

      typo3 interest:create ... --data='{"title":"Test Name","pid":"siteRootPage"}'

      echo -n '{"title":"Test Name","pid":"siteRootPage"}' | typo3 interest:create ...

.. confval:: --disableReferenceIndex

   :Name: `--disableReferenceIndex`
   :Shortcut: *none*
   :Type: Boolean

   Disable updating the reference index during the request. This has a positive
   performance impact. You can (and should) reindex the reference index manually
   afterwards.

   .. code-block:: bash

      typo3 interest:create ... --disableReferenceIndex

.. confval:: -m | --metaData

   :Name: `--metaData`
   :Shortcut: `-m`
   :Type: JSON string

   Meta data for the operation.

   .. code-block:: bash

      typo3 interest:create ... --metaData='{"context":"NewZealand"}'

.. _implementing-cli-commands:

Available commands/endpoints
----------------------------

All commands can be executed using TYPO3's default CLI endpoint,
`typo3 [command]`, e.g. `typo3 interest:create ...`.

The commands share these arguments:

`ENDPOINT`
   The name of the table, e.g. `tt_content`.
`REMOTE_ID`
   The :ref:`remote ID <what-it-does-remote-ids>` of the record.
`LANGUAGE`
   The language as an RFC 1766/3066 string, e.g. `nb` or `sv-SE`.
`WORKSPACE`
   The :ref:`workspace <implementing-workspaces>`: `live`, a workspace ID, or a
   workspace's API identifier.

.. _implementing-cli-clearhash:

interest:clearhash
~~~~~~~~~~~~~~~~~~

Interest stores a hash of the data in each operation together with the remote
ID. This command clears this hash. The hash is used to prevent an operation from
being executed repeatedly.

Sometimes, especially in connection with testing, clearing the hash and
re-running the operation makes sense.

If you don't supply a `REMOTE_ID`, the hashes of all records are cleared.

.. code-block:: bash

   typo3 interest:clearhash [REMOTE_ID] [-c|--contains]

.. _implementing-cli-clearhash-options:

Options
^^^^^^^

.. confval:: -c | --contains

   :Name: `--contains`
   :Shortcut: `-c`
   :Type: boolean

   Interpret `REMOTE_ID` as a partial remote ID and match any remote ID
   containing this string.

.. _implementing-cli-create:

interest:create
~~~~~~~~~~~~~~~

Create a record.

.. code-block:: bash

   typo3 interest:create ENDPOINT REMOTE_ID [LANGUAGE [WORKSPACE]] [-u|--update] [-d|--data]  [-m|--metaData] [-b|--batch] [--disableReferenceIndex]

.. _implementing-cli-create-options:

Additional options
^^^^^^^^^^^^^^^^^^

.. confval:: -u | --update

   :Name: `--update`
   :Shortcut: `-u`
   :Type: boolean

   If the record already exists, update it instead.

.. _implementing-cli-deferred:

interest:deferred
~~~~~~~~~~~~~~~~~

.. versionadded:: 4.4

List the operations that are :ref:`deferred <what-it-does-track-relations-and-defer>`
because another record hasn't been created yet, starting with the oldest. If an
operation has been waiting for a long time, there might be a mistake in the
remote ID it's waiting for.

.. code-block:: bash

   typo3 interest:deferred [-w|--waiting-for] [-o|--older-than] [-l|--limit] [--delete]

   # Delete operations that have been waiting for more than 90 days.
   typo3 interest:deferred --delete --older-than="90 days ago"

This command can also be executed by the TYPO3 scheduler.

.. _implementing-cli-deferred-options:

Options
^^^^^^^

.. confval:: -w | --waiting-for

   :Name: `--waiting-for`
   :Shortcut: `-w`
   :Type: string

   Only include operations waiting for this remote ID.

.. confval:: -o | --older-than

   :Name: `--older-than`
   :Shortcut: `-o`
   :Type: string

   Only include operations deferred before this time. Use any time in the past
   that is understood by PHP's `strtotime()
   <https://www.php.net/manual/en/datetime.formats.php>`__, for example
   `12 hours ago`, `last monday`, or `2026-12-01`.

.. confval:: -l | --limit

   :Name: `--limit`
   :Shortcut: `-l`
   :Type: int
   :Default: 100

   The maximum number of operations to list.

.. confval:: --delete

   :Name: `--delete`
   :Shortcut: *none*
   :Type: boolean

   Delete the operations instead of listing them. They will never be executed.
   Requires `--older-than`.

.. _implementing-cli-delete:

interest:delete
~~~~~~~~~~~~~~~

Delete a record.

.. tip::

   The `REMOTE_ID` argument can be a comma-separated list of remote IDs.

.. code-block:: bash

   typo3 interest:delete REMOTE_ID [LANGUAGE [WORKSPACE]] [--disableReferenceIndex]

.. _implementing-cli-pendingrelations:

interest:pendingrelations
~~~~~~~~~~~~~~~~~~~~~~~~~

View statistics and optionally try to resolve pending relations.

.. code-block:: bash

   typo3 interest:pendingrelations [-r|--resolve]

.. _implementing-cli-pendingrelations-options:

Options
^^^^^^^

.. confval:: -r | --resolve

   :Name: `--resolve`
   :Shortcut: `-r`
   :Type: boolean

   Try to resolve any resolvable pending relations in addition to showing
   statistics.

.. _implementing-cli-prune:

interest:prune
~~~~~~~~~~~~~~

.. versionadded:: 4.4

Delete live records that your data source no longer mentions. Interest
remembers :ref:`when a remote ID was last touched <extending-touch>`, which also
happens if a request didn't change anything. This means that you can delete
outdated records if your data source regularly sends all records.

.. code-block:: bash

   typo3 interest:prune -s|--untouched-since [-t|--table] [-m|--max] [--dry-run]

   # See which content elements and pages haven't been mentioned for two days.
   typo3 interest:prune --untouched-since="2 days ago" --table=tt_content --table=pages --dry-run

   # Delete them, but not if there are more than 100.
   typo3 interest:prune --untouched-since="2 days ago" --table=tt_content --table=pages --max=100

.. warning::

   If your data source stops sending data, its records become outdated. Go back
   further than the time between two complete imports and set `--max`, so a
   failed import doesn't delete your content.

Remote IDs marked as "Manual" in the backend are never deleted. This command can
also be executed by the TYPO3 scheduler.

.. _implementing-cli-prune-options:

Options
^^^^^^^

.. confval:: -s | --untouched-since

   :Name: `--untouched-since`
   :Shortcut: `-s`
   :Type: string
   :Required: true

   Delete records that have not been mentioned since this time. Use any time in
   the past that is understood by PHP's `strtotime()
   <https://www.php.net/manual/en/datetime.formats.php>`__, for example
   `12 hours ago`, `last monday`, or `2026-12-01`.

.. confval:: -t | --table

   :Name: `--table`
   :Shortcut: `-t`
   :Type: string

   Only delete records in this table. Can be used multiple times. If omitted,
   records in all tables are deleted.

.. confval:: -m | --max

   :Name: `--max`
   :Shortcut: `-m`
   :Type: int

   If there are more outdated records than this, no records are deleted and the
   command fails.

.. confval:: --dry-run

   :Name: `--dry-run`
   :Shortcut: *none*
   :Type: boolean

   List the records without deleting them.

.. _implementing-cli-update:

interest:update
~~~~~~~~~~~~~~~

Update a record.

.. code-block:: bash

   typo3 interest:update ENDPOINT REMOTE_ID [LANGUAGE [WORKSPACE]] [-c|--create] [-d|--data]  [-m|--metaData] [-b|--batch] [--disableReferenceIndex]

.. _implementing-cli-update-create:

Additional options
^^^^^^^^^^^^^^^^^^

.. confval:: -c | --create

   :Name: `--create`
   :Shortcut: `-c`
   :Type: boolean

   If the record doesn't exist, create it instead.

