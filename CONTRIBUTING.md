# Contributing Guidelines

Thank you for contributing to the Inventory Management System!

## Development Workflow

1. **Fork or Clone the Repository**:
   ```bash
   git clone https://github.com/BzSiam25/-Inventory.git
   cd -Inventory
   ```

2. **Branching Strategy**:
   - Create a feature or bugfix branch from `master`:
     ```bash
     git checkout -b feature/your-feature-name
     ```

3. **Local Development with Docker**:
   - Start the complete local environment:
     ```bash
     docker compose up -d
     ```
   - Application runs at: `http://localhost:8080`
   - phpMyAdmin runs at: `http://localhost:8081`

4. **Coding Standards**:
   - Maintain clean, readable code adhering to `.editorconfig`.
   - All database calls must use prepared PDO statements to prevent SQL injection.
   - Run PHP syntax checks before committing:
     ```bash
     php -l filename.php
     ```

5. **Commit Conventions**:
   - Use descriptive commit messages:
     - `feat: add export to excel for asset audits`
     - `fix: resolve session expiration on requisition form`
     - `docs: update deployment instructions in README`

6. **Submitting a Pull Request**:
   - Push your branch and open a Pull Request against `master`.
   - Ensure the automated CI pipeline passes.
