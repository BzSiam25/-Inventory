document.addEventListener("DOMContentLoaded", () => {
  // Form elements
  const loginForm = document.getElementById("loginForm")
  const signUpForm = document.getElementById("signUpForm")
  const forgetPasswordForm = document.getElementById("forgetPasswordForm")
  const loginUserRadio = document.getElementById("login_user")
  const loginAdminRadio = document.getElementById("login_admin")
  const factorySelect = document.getElementById("factory-select")

  // Error message elements
  const loginErrorMessage = document.getElementById("login-error-message")
  const signUpErrorMessage = document.getElementById("error-message")
  const forgetErrorMessage = document.getElementById("forget-error-message")

  // Add input focus effects for enhanced UI
  const formInputs = document.querySelectorAll(".form-control, .form-select")
  formInputs.forEach((input) => {
    input.addEventListener("focus", function () {
      this.parentElement.classList.add("focused")
    })

    input.addEventListener("blur", function () {
      this.parentElement.classList.remove("focused")

      // Simple validation on blur
      if (this.value.trim() !== "") {
        this.classList.add("is-valid")
        this.classList.remove("is-invalid")
      } else if (this.hasAttribute("required")) {
        this.classList.add("is-invalid")
        this.classList.remove("is-valid")
      }
    })
  })

  // Function to update form fields based on role selection
  function updateFormFields() {
    if (loginAdminRadio.checked) {
      factorySelect.style.display = "none" // Hide factory select for Admin
      factorySelect.querySelector("select").removeAttribute("required")
    } else {
      factorySelect.style.display = "block" // Show factory select for User
      factorySelect.querySelector("select").setAttribute("required", true)
    }
  }

  // Event listeners for role selection radio buttons
  loginUserRadio.addEventListener("change", updateFormFields)
  loginAdminRadio.addEventListener("change", updateFormFields)

  // Initial check to set the correct form fields on page load
  updateFormFields()

  // Handle Sign Up form submission and password verification
  if (signUpForm) {
    signUpForm.addEventListener("submit", function (e) {
      e.preventDefault()

      var enteredPassword = document.getElementById("verifyPassword").value
      var correctPassword = "admin123" // Replace with the actual admin password logic

      // Add visual feedback during verification
      const submitBtn = this.querySelector('button[type="submit"]')
      submitBtn.innerHTML =
        '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Verifying...'
      submitBtn.disabled = true

      // Simulate a slight delay for better UX
      setTimeout(() => {
        // Check if entered password matches the correct password
        if (enteredPassword === correctPassword) {
          window.location.href = "register.php" // Redirect to registration page
        } else {
          signUpErrorMessage.classList.remove("d-none") // Show error message
          submitBtn.innerHTML = "Verify"
          submitBtn.disabled = false

          // Highlight the password field as invalid
          document.getElementById("verifyPassword").classList.add("is-invalid")
        }
      }, 800)
    })
  }

  // Handle Forget Password form submission and password verification
  if (forgetPasswordForm) {
    forgetPasswordForm.addEventListener("submit", function (e) {
      e.preventDefault()

      var enteredPassword = document.getElementById("verifyPasswordForget").value
      var correctPassword = "admin123" // Replace with the actual admin password logic

      // Add visual feedback during verification
      const submitBtn = this.querySelector('button[type="submit"]')
      submitBtn.innerHTML =
        '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Verifying...'
      submitBtn.disabled = true

      // Simulate a slight delay for better UX
      setTimeout(() => {
        // Check if entered password matches the correct password
        if (enteredPassword === correctPassword) {
          window.location.href = "forget_password.php" // Redirect to forgot password page
        } else {
          forgetErrorMessage.classList.remove("d-none") // Show error message
          submitBtn.innerHTML = "Verify"
          submitBtn.disabled = false

          // Highlight the password field as invalid
          document.getElementById("verifyPasswordForget").classList.add("is-invalid")
        }
      }, 800)
    })
  }

  // Handle Login form submission with AJAX
  if (loginForm) {
    loginForm.addEventListener("submit", function (e) {
      e.preventDefault() // Prevent default form submission

      // Get the form data
      const formData = new FormData(this)

      // Add the `admin_login` field dynamically based on role selection
      const isAdmin = loginAdminRadio.checked
      formData.append("admin_login", isAdmin ? "true" : "false")

      // Add visual feedback during login attempt
      const submitBtn = this.querySelector('button[type="submit"]')
      const originalBtnText = submitBtn.innerHTML
      submitBtn.innerHTML =
        '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Logging in...'
      submitBtn.disabled = true

      // Hide any previous error messages
      loginErrorMessage.classList.add("d-none")

      // Create an AJAX request using Fetch API
      fetch("process_login.php", {
        method: "POST",
        body: formData,
      })
        .then((response) => response.json()) // Parse JSON response
        .then((data) => {
          if (data.status === "success") {
            // Add success animation before redirect
            submitBtn.innerHTML =
              '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Success!'
            submitBtn.classList.remove("btn-primary")
            submitBtn.classList.add("btn-success")

            // Redirect to the dashboard after a short delay
            setTimeout(() => {
              window.location.href = "dashboard.php"
            }, 800)
          } else {
            // Display error message if login fails
            loginErrorMessage.textContent = data.message
            loginErrorMessage.classList.remove("d-none") // Show the error message

            // Reset button state
            submitBtn.innerHTML = originalBtnText
            submitBtn.disabled = false

            // Shake animation for error feedback
            loginForm.classList.add("shake-animation")
            setTimeout(() => {
              loginForm.classList.remove("shake-animation")
            }, 500)
          }
        })
        .catch((error) => {
          console.error("Error:", error)

          // Display generic error message
          loginErrorMessage.textContent = "An error occurred. Please try again."
          loginErrorMessage.classList.remove("d-none")

          // Reset button state
          submitBtn.innerHTML = originalBtnText
          submitBtn.disabled = false
        })
    })
  }

  // Add password visibility toggle functionality
  const passwordFields = document.querySelectorAll('input[type="password"]')
  passwordFields.forEach((field) => {
    // Create toggle button
    const toggleBtn = document.createElement("button")
    toggleBtn.type = "button"
    toggleBtn.className = "btn btn-sm password-toggle"
    toggleBtn.innerHTML =''
    toggleBtn.style.position = "absolute"
    toggleBtn.style.right = "10px"
    toggleBtn.style.top = "50%"
    toggleBtn.style.transform = "translateY(-50%)"
    toggleBtn.style.zIndex = "10"
    toggleBtn.style.background = "transparent"
    toggleBtn.style.border = "none"
    toggleBtn.style.color = "#6c757d"

    // Position the parent relatively for absolute positioning of the button
    field.parentElement.style.position = "relative"

    // Insert the button after the password field
    field.parentElement.appendChild(toggleBtn)

    // Add event listener to toggle password visibility
    toggleBtn.addEventListener("click", function () {
      const type = field.getAttribute("type") === "password" ? "text" : "password"
      field.setAttribute("type", type)

      // Toggle the eye icon
      if (type === "text") {
        this.innerHTML =
          '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye-slash" viewBox="0 0 16 16"><path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7.028 7.028 0 0 0-2.79.588l.77.771A5.944 5.944 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.134 13.134 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755-.165.165-.337.328-.517.486l.708.709z"/><path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829l.822.822zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829z"/><path d="M3.35 5.47c-.18.16-.353.322-.518.487A13.134 13.134 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7.029 7.029 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12-.708.708z"/></svg>'
      } else {
        this.innerHTML =
          '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye" viewBox="0 0 16 16"><path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8zM1.173 8a13.133 13.133 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.133 13.133 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5c-2.12 0-3.879-1.168-5.168-2.457A13.134 13.134 0 0 1 1.172 8z"/><path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0z"/></svg>'
      }
    })
  })
})

// Add CSS for shake animation
const style = document.createElement("style")
style.textContent = `
@keyframes shake {
    0%, 100% { transform: translateX(0); }
    10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
    20%, 40%, 60%, 80% { transform: translateX(5px); }
  }
  
  .shake-animation {
    animation: shake 0.5s cubic-bezier(.36,.07,.19,.97) both;
  }
  
  .focused {
    position: relative;
  }
  
  .focused::after {
    content: '';
    position: absolute;
    bottom: -2px;
    left: 0;
    width: 100%;
    height: 2px;
    background: linear-gradient(to right, #1a237e, #3949ab);
    transform: scaleX(0);
    transition: transform 0.3s ease;
  }
  
  .focused.active::after {
    transform: scaleX(1);
  }
`
document.head.appendChild(style)
