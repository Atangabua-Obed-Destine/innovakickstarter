// Order desk with Google Forms, Google Sheets and Apps Script.
// Form questions, in this order: Your name | Product | How many? | When do you need it? (type: Date)
// The sheet then has these columns: A Timestamp, B name, C product, D quantity, E date. Add the title "Status" in F1.

const ZONE = "Africa/Douala";

// Runs when somebody sends the form (trigger: From spreadsheet, On form submit).
function onOrder(e) {
  const sheet = e.range.getSheet(), row = e.range.getRow();
  const [sentAt, customer, product, quantity, neededBy] = sheet.getRange(row, 1, 1, 5).getValues()[0];

  sheet.getRange(row, 6).setValue("new");

  const day = d => Utilities.formatDate(new Date(d), ZONE, "yyyy-MM-dd");
  const urgent = day(neededBy) <= day(new Date());
  const subject = (urgent ? "URGENT today: " : "New order: ") + quantity + " x " + product;

  // The message goes to your own address. Later it can go to the person in the shop.
  MailApp.sendEmail(Session.getEffectiveUser().getEmail(), subject, "For " + customer + ", needed by " + day(neededBy) + ".");
}
