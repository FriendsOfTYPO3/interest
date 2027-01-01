.. include:: ../Includes.txt

.. _implementing:

============
Implementing
============

.. toctree::
   :maxdepth: 5
   :titlesonly:
   :glob:

   Cli/Index
   BackendModule/Index
   Rest/Index
   OpenApi/Index
   Webhook/Index
   DataArray/Index
   FileHandling/Index
   Extending/Index

.. _choosing-rest-or-cli:

Choosing REST or CLI?
=====================

The extension supports REST, CLI (Command Line Interface), and webhook endpoints.
Which one you use depends on your needs, but here's the way we usually keep
them apart:

* Use **CLI** when the service sending data to the extension is in the same
  environment. This is good for situations where you need more advanced parsing
  and transformation of input data.
* Use **REST** when the data source is external and supports REST export.
  `DataCater <https://datacater.io/?utm_source=ext_interest>`__ is an ETL
  (Extract Transform Load) service that integrates well with the Interest
  extension's REST API.
* Use **Webhook** to utilize TYPO3's built-in reactions support to authenticate
  a *REST*-like request (see above).

.. _common-properties:

Common Properties
=================

Which-ever implementation you choose, there are a number of common properties
that you will be using:

**[table]**
   The name of the table you are writing records to.

**[remoteId]**
   The record reference. See: :ref:`what-it-does-remote-ids`

**[language]**
   A language as an RFC 1766/3066 string, e.g. `nb` or `sv-SE`. Will be set to
   the default language if not supplied.

**[workspace]**
   The workspace to write to: `live`, a workspace ID, or a workspace's
   :ref:`API identifier <implementing-workspaces>`. Will be set to the
   :ref:`default workspace <confval-default-workspace>` if not supplied.

**[data]**
   The data you would like to write to a record. Compatible with DataHandler,
   but using remote IDs for references.

   .. code-block:: json

      {
         "title": "What are you inteRESTed in?",
         "item_count": 100,
         "images": [
            "Reference-File-543",
            "Reference-File-876"
         ],
         "page": ["Page-916"]
      }

   .. tip::

      Please note that arrays of references can only be numeric arrays!

**[metaData]**
   Additional data, external to the record data, sent with a request. Can be
   used in conditions and transformations. See: :ref:`userts-accessing-metadata`

.. _implementing-workspaces:

Workspaces
==========

.. versionadded:: 4.3

If the system extension `typo3/cms-workspaces` is installed, you can create,
update, and delete records in a workspace. The changes aren't visible on the
website until an editor publishes them.

Give the workspace a name to use in requests in the field
:guilabel:`API identifier` in the workspace record, e.g. `spring-campaign`. It
can contain lowercase letters, digits, hyphens, and underscores, but not only
digits. The identifier `live` is reserved for the live workspace. You can also
use the workspace's ID, which is `0` for the live workspace.

.. code-block:: text

   http://www.example.org/rest/tt_content/Article-1/en/spring-campaign
   http://www.example.org/rest/tt_content/Article-1?workspace=live

The backend user must have access to the workspace. Requests fail if the user
doesn't have access (status 403) or the workspace doesn't exist (status 400).
They never fall back to the live workspace. If the workspace is limited to parts
of the page tree, requests can only change records there. This doesn't apply to
admin users.

If a request doesn't include a workspace, the
:ref:`default workspace <confval-default-workspace>` is used. The workspace the
backend user has selected in the TYPO3 backend has no effect.

If the default is the live workspace, but the backend user only has access to a
single other workspace, that workspace is used instead.

.. _implementing-workspaces-visibility:

Which Records Exist in a Workspace
----------------------------------

A workspace consists of the live records and its own drafts. Records that only
exist as a draft are unknown to the live workspace and other workspaces:

*  Updating or deleting them there fails with status 404.
*  Creating them there fails with status 409, as a remote ID can only be used
   once. Publish or discard the draft first.
*  Relations to them wait until the draft is published. The same applies to
   records on a page that only exists as a draft.

This happens automatically when an editor publishes the draft, using the
editor's permissions. If the editor isn't allowed to change the related record,
an error is logged and the relation keeps waiting. You can add it later using
the :ref:`pending relations command <implementing-cli-pendingrelations>`.

A repeated request is usually ignored if the data hasn't changed. In a
workspace, it's always executed, because the draft might have been discarded.

.. note::

   *  A draft contains all fields of the record. Publishing it also overwrites
      changes made to the live record after the draft was created. Avoid sending
      the same record to the live workspace and another workspace at the same
      time.
   *  Files are not versioned. They are available immediately, but file
      references are part of the workspace.
