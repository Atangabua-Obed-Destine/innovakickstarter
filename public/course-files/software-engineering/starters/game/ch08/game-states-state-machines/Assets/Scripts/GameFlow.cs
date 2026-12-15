using MarketRush.Logic;
using UnityEngine;
using UnityEngine.InputSystem;

/// <summary>The Unity side of the game states. The rules live in GameStateMachine (plain C#);
/// this script only reads keys, stops or starts time, and shows the right screen.</summary>
public class GameFlow : MonoBehaviour
{
    [SerializeField] private DayController day;

    [Header("Screens (built in the Game UI lesson; may stay empty until then)")]
    [SerializeField] private GameObject menuPanel;
    [SerializeField] private GameObject pausePanel;
    [SerializeField] private GameObject dayOverPanel;

    private readonly GameStateMachine states = new GameStateMachine();
    private InputAction pauseAction;
    private InputAction continueAction;
    private int dayNumber = 1;

    public GameState Current => states.Current;
    public int DayNumber => dayNumber;

    void Awake()
    {
        // The two actions you add to InputSystem_Actions in step 4.
        pauseAction = InputSystem.actions.FindAction("Pause");
        continueAction = InputSystem.actions.FindAction("Continue");
        states.Changed += OnStateChanged;
    }

    void OnDestroy()
    {
        states.Changed -= OnStateChanged;
    }

    void Start()
    {
        // A new scene starts on the Menu. Time.timeScale is global and survives scene loads, so set it here too.
        Time.timeScale = 0f;
        ShowScreenFor(GameState.Menu);
    }

    void Update()
    {
        // TODO 4: if the Pause action was pressed this frame (WasPressedThisFrame):
        //         Playing -> Pause(), Paused -> Resume(). In any other state, do nothing.

        // TODO 5: if the Continue action was pressed this frame:
        //         Menu -> Play(), Paused -> Resume(), DayOver -> NextOrRetry().
    }

    // Buttons call these public methods (wired in the Game UI lesson). Keys call them too.
    public void Play() => StartDay(1);
    public void Pause() => states.TryChange(GameState.Paused);
    public void Resume() => states.TryChange(GameState.Playing);
    public void BackToMenu() => states.TryChange(GameState.Menu);
    public void NextDay() => StartDay(dayNumber + 1);
    public void RetryDay() => StartDay(dayNumber);

    /// <summary>DayController calls this when the 90 seconds or the hearts run out.</summary>
    public void DayIsOver() => states.TryChange(GameState.DayOver);

    private void NextOrRetry()
    {
        // At least one star (DayRules.Stars) means the target was met: go to the next day. Otherwise retry.
        int stars = DayRules.Stars(day.Takings, DayRules.Target(dayNumber), day.CustomersLost);
        if (stars > 0) NextDay(); else RetryDay();
    }

    private void StartDay(int number)
    {
        // TODO 6: a new day may only start from the Menu or from DayOver.
        //         1) If the game is Paused, return (Resume is the way back, not a new day).
        //         2) Ask the machine to move to Playing; if it refuses, return.
        //         3) Remember the day number and call day.BeginDay(...) with it.
    }

    private void OnStateChanged(GameState from, GameState to)
    {
        // TODO 3: time runs only while Playing. Set Time.timeScale to 1 when 'to' is Playing, otherwise 0.
        ShowScreenFor(to);
        Debug.Log($"Game state: {from} -> {to} (day {dayNumber})");
    }

    private void ShowScreenFor(GameState state)
    {
        SetShown(menuPanel, state == GameState.Menu);
        SetShown(pausePanel, state == GameState.Paused);
        SetShown(dayOverPanel, state == GameState.DayOver);
    }

    private static void SetShown(GameObject panel, bool shown)
    {
        if (panel != null) panel.SetActive(shown);
    }
}
