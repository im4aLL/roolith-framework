### General
- if you make any change, make sure composer test, lint and analyse passes without error or warnings
- private/protected method in class should start with underscore (_) e.g. _privateMethodName
- if you find any problem in PHP package, do not try to find workaround
- if you make any changes in core framework, scan documentation website once and if you find things are missing then ask for approval to update or add pages in documentation site

### Admin panel
- In view file, no need to escape variable unless data if coming from user input. Prefer using `escape` method if needed. 
- do not create custom styles on the fly, use roolith-css classes
