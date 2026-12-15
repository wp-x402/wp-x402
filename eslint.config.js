import neostandard from 'neostandard'

// neostandard: the successor to standard, run through ESLint. `npm run eslint` lints changed files (CI);
// `npm run eslint:full` lints everything.
export default neostandard({
  env: ['browser'],
  ignores: ['assets/vendor/**', 'vendor/**', 'wordpress/**', 'tests/**']
})
