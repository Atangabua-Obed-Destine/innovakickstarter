using MarketRush.Logic;
using TMPro;
using UnityEngine;
using UnityEngine.InputSystem;
using UnityEngine.SceneManagement;

// Runs one market day: the clock, the hearts, the takings, the HUD, and "Day over".
public class DayController : MonoBehaviour
{
    [SerializeField] private float dayLengthSeconds = 90f;

    [Header("HUD texts (UI > Text - TextMeshPro)")]
    [SerializeField] private TMP_Text takingsText;
    [SerializeField] private TMP_Text timeText;
    [SerializeField] private TMP_Text heartsText;
    [SerializeField] private TMP_Text dayOverText;

    [Header("What stops when the day is over")]
    [SerializeField] private PlayerMovement playerMovement;
    [SerializeField] private CustomerSpawner spawner;

    private float timeLeft;
    private int hearts;
    private int takings;
    private InputAction restartAction;

    public bool IsOver { get; private set; }

    private void Start()
    {
        // TODO 1: start the day: full time, the starting hearts from DayRules (not a number you type), 0 takings.
        // TODO 2: find the "Restart" action you added to InputSystem_Actions. If it is missing, Debug.LogError(...).
        // TODO 3: hide the "Day over" text, then show the HUD with RefreshHud().
    }

    private void Update()
    {
        if (IsOver)
        {
            // TODO 4: if the Restart action was pressed THIS frame, load the active scene again.
            //         Hint: SceneManager.LoadScene(...) and SceneManager.GetActiveScene().
            return;
        }

        // TODO 5: count the time down (never below 0). At 0, end the day. Then refresh the HUD.
    }

    // Carrier calls this when the right product reaches the right customer.
    public void RecordSale(int priceFcfa)
    {
        // TODO 6: ignore sales after the day is over. Otherwise add the price to takings and refresh the HUD.
    }

    // CustomerSpawner calls this when a customer gives up and leaves.
    public void LoseHeart()
    {
        // TODO 7: ignore it after the day is over. Otherwise take one heart (never below 0).
        //         At 0 hearts, end the day. Refresh the HUD.
    }

    private void EndDay()
    {
        // TODO 8: mark the day as over, switch off the player's movement and the spawner
        //         (a component has an "enabled" switch), and show the "Day over" text with the
        //         takings and "Press R to play again".
    }

    private void RefreshHud()
    {
        // TODO 9: show "Takings: 3,520 FCFA" (use Money.FormatFcfa), "Time: 87 s" (whole seconds, rounded up)
        //         and "Hearts: 3".
    }
}
